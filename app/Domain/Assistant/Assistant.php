<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use App\Domain\Assistant\Models\AssistantReport;
use App\Domain\Assistant\Models\Conversation;
use App\Domain\Assistant\Models\Message;
use App\Domain\Assistant\Tools\ToolBox;
use App\Domain\Audit\Services\AuditTrail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The admin panel's assistant: a panel user asks, Claude answers from read-only, totals-only
 * lookups (Tools\ToolBox).
 *
 * A question is answered in steps, one call to Claude each: the page asks for the next step
 * until the answer is done. So no web request waits on more than one reply, and nothing goes
 * through the queue that the wallet callbacks use.
 *
 * Each turn is stored with the API's exact content blocks and sent back unchanged with the next
 * question (Claude's thinking blocks must not be altered). History is only ever appended to.
 * Every question asked goes into the audit log once it is answered (or fails), with the
 * lookups it made.
 */
final class Assistant
{
    public const DONE = 'done';

    public const MORE = 'more';

    public const BUSY = 'busy';

    public function __construct(
        private readonly AssistantModel $model,
        private readonly ToolBox $tools,
        private readonly Prompt $prompt,
        private readonly AuditTrail $audit,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('assistant.enabled', true);
    }

    /** A new conversation, with its first question. */
    public function start(User $user, string $question): Conversation
    {
        return $this->open($user, $question, Str::limit(preg_replace('/\s+/u', ' ', trim($question)) ?? $question, 80));
    }

    /** A new conversation that asks a ready-made report's question, named after the report. */
    public function run(User $user, AssistantReport $report): Conversation
    {
        abort_unless(AssistantReport::query()->visibleTo($user)->whereKey($report->getKey())->exists(), 404);

        return $this->open($user, $report->prompt, Str::limit($report->name, 80), $report->name);
    }

    /** A follow-up question in an existing conversation. */
    public function ask(Conversation $conversation, User $user, string $question): void
    {
        $this->assertOwner($conversation, $user);
        if ($conversation->isWorking()) {
            throw new CannotAsk('Still answering the last question.');
        }
        $question = $this->checked($user, $question);

        DB::transaction(fn () => $this->append($conversation, $question));
    }

    /**
     * One call to Claude for the question being answered, and the lookups it asks for.
     *
     * @return self::DONE|self::MORE|self::BUSY more: call again for the next step; busy: a step is already running
     */
    public function step(Conversation $conversation, User $user): string
    {
        $this->assertOwner($conversation, $user);
        $lock = Cache::lock(self::lockKey($conversation), (int) config('assistant.timeout', 90) * 3);
        if (! $lock->get()) {
            return self::BUSY;
        }

        try {
            $conversation->refresh();
            if (! $conversation->isWorking()) {
                return self::DONE;
            }
            // A request that died after storing a reply but before acting on it: carry on from it.
            $last = $conversation->messages()->reorder()->orderByDesc('id')->first();
            if ($last?->kind() === Message::REPLY) {
                $calls = self::calls($last->content);
                if (($last->meta['stop_reason'] ?? null) === 'tool_use' && $calls !== []) {
                    $this->runLookups($conversation, $user, $calls);

                    return self::MORE;
                }
                $this->settle($conversation, $user, $calls, $last->meta['stop_reason'] ?? null);

                return self::DONE;
            }

            if ($conversation->steps >= max(1, (int) config('assistant.max_steps', 8))) {
                $this->finish($conversation, $user, 'too_many_steps', 'This question needed more lookups than one answer may make. Try a narrower question.');

                return self::DONE;
            }

            try {
                $reply = $this->model->reply(
                    $this->prompt->for($user),
                    $conversation->messages()->get()->map(fn (Message $m): array => self::forApi($m))->all(),
                    $this->tools->definitions(),
                );
            } catch (AssistantUnavailable $e) {
                $this->finish($conversation, $user, 'failed', $e->getMessage());

                return self::DONE;
            }

            $conversation->increment('steps');

            if ($reply['content'] === []) {
                $this->finish($conversation, $user, 'failed', 'Claude sent back an empty answer. Try asking again.');

                return self::DONE;
            }

            $conversation->messages()->create([
                'role' => 'assistant',
                'content' => $reply['content'],
                'meta' => array_filter([
                    'kind' => Message::REPLY,
                    'model' => $reply['model'],
                    'stop_reason' => $reply['stop_reason'],
                    'refusal' => $reply['refusal'],
                    'usage' => $reply['usage'],
                ], fn (mixed $v): bool => $v !== null),
            ]);

            $calls = self::calls($reply['content']);

            if ($reply['stop_reason'] === 'tool_use' && $calls !== []) {
                $this->runLookups($conversation, $user, $calls);

                return self::MORE;
            }

            $this->settle($conversation, $user, $calls, $reply['stop_reason']);

            return self::DONE;
        } finally {
            $lock->release();
        }
    }

    /** Asks again after an answer broke off (Claude busy, a timeout…), from where it stopped. */
    public function retry(Conversation $conversation, User $user): void
    {
        $this->assertOwner($conversation, $user);
        if ($conversation->status !== Conversation::FAILED) {
            return;
        }
        $conversation->forceFill(['status' => Conversation::WORKING, 'steps' => 0, 'error' => null])->save();
    }

    /**
     * Deletes one of the user's chats with its messages. The audit log keeps what each question
     * asked. A chat whose answer is being written right now is left alone: false.
     */
    public function delete(Conversation $conversation, User $user): bool
    {
        $this->assertOwner($conversation, $user);
        $lock = Cache::lock(self::lockKey($conversation), (int) config('assistant.timeout', 90) * 3);
        if (! $lock->get()) {
            return false;
        }

        try {
            DB::transaction(function () use ($conversation, $user): void {
                $questions = Message::query()->where('conversation_id', $conversation->getKey())->where('meta->kind', Message::QUESTION)->count();

                Message::query()->where('conversation_id', $conversation->getKey())->delete();
                $conversation->delete();

                $this->audit->record('deleted_assistant_chat', changes: ['questions' => $questions], actor: $user, target: [
                    'type' => 'Assistant chat',
                    'id' => (string) $conversation->getKey(),
                    'label' => $conversation->title,
                ]);
            });
        } finally {
            $lock->release();
        }

        return true;
    }

    /**
     * Deletes all of the user's chats but those being answered right now.
     *
     * @return array{deleted: int, kept: int}
     */
    public function deleteAll(User $user): array
    {
        $deleted = 0;
        $kept = 0;
        Conversation::query()->where('user_id', $user->getKey())->orderBy('id')->each(
            function (Conversation $conversation) use ($user, &$deleted, &$kept): void {
                $this->delete($conversation, $user) ? $deleted++ : $kept++;
            },
        );

        return ['deleted' => $deleted, 'kept' => $kept];
    }

    /** Questions the user may still ask today (UTC); null when there is no limit. */
    public function remainingToday(User $user): ?int
    {
        $limit = (int) config('assistant.daily_questions', 100);
        if ($limit <= 0) {
            return null;
        }

        $asked = Message::query()
            ->whereIn('conversation_id', Conversation::query()->where('user_id', $user->getKey())->select('id'))
            ->where('role', 'user')
            ->where('meta->kind', Message::QUESTION)
            ->where('created_at', '>=', CarbonImmutable::now('UTC')->startOfDay())
            ->count();

        return max(0, $limit - $asked);
    }

    /**
     * The conversation as the page shows it: questions, the lookups made for them, and answers.
     *
     * @return list<array{type: string, text?: string, html?: string, lookups?: list<array{label: string, error: bool}>, note?: string|null}>
     */
    public function transcript(Conversation $conversation): array
    {
        $items = [];
        foreach ($conversation->messages()->get() as $message) {
            $meta = $message->meta ?? [];
            switch ($message->kind()) {
                case Message::QUESTION:
                    $items[] = ['type' => 'question', 'text' => (string) ($meta['question'] ?? '')];
                    break;
                case Message::TOOL_RESULTS:
                    $items[] = ['type' => 'lookups', 'lookups' => array_map(
                        fn (array $l): array => ['label' => (string) ($l['label'] ?? $l['name'] ?? ''), 'error' => (bool) ($l['error'] ?? false)],
                        (array) ($meta['lookups'] ?? []),
                    )];
                    break;
                case Message::REPLY:
                    $text = trim(implode("\n\n", array_map(
                        fn (array $b): string => (string) $b['text'],
                        array_filter($message->content, fn (array $b): bool => ($b['type'] ?? null) === 'text' && is_string($b['text'] ?? null)),
                    )));
                    $note = match ($meta['stop_reason'] ?? null) {
                        'refusal' => 'Claude declined to answer this.',
                        'max_tokens' => 'The answer was cut short. Ask for a shorter answer or a narrower question.',
                        default => null,
                    };
                    if ($text !== '' || $note !== null) {
                        $items[] = ['type' => 'answer', 'html' => self::markdown($text), 'note' => $note];
                    }
                    break;
            }
        }

        return $items;
    }

    /** Claude's markdown as safe HTML: raw HTML is escaped, unsafe links are dropped. */
    public static function markdown(string $text): string
    {
        return $text === '' ? '' : Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /**
     * A message as the API takes it. A lookup called with no input was stored as {} and reads
     * back as an empty PHP array, which would go out as [].
     *
     * @return array{role: string, content: list<array<string, mixed>>}
     */
    private static function forApi(Message $message): array
    {
        $content = array_map(function (array $block): array {
            if (in_array($block['type'] ?? null, ['tool_use', 'server_tool_use'], true) && ($block['input'] ?? null) === []) {
                $block['input'] = new \stdClass;
            }

            return $block;
        }, $message->content);

        return ['role' => $message->role, 'content' => $content];
    }

    /**
     * The lookups a reply asks for.
     *
     * @param  list<array<string, mixed>>  $content
     * @return list<array<string, mixed>>
     */
    private static function calls(array $content): array
    {
        return array_values(array_filter($content, fn (array $b): bool => ($b['type'] ?? null) === 'tool_use'));
    }

    private function checked(User $user, string $question): string
    {
        $question = trim($question);
        if ($question === '') {
            throw new CannotAsk('Type a question first.');
        }
        $max = (int) config('assistant.max_question_length', 2000);
        if (mb_strlen($question) > $max) {
            throw new CannotAsk("Questions can be at most {$max} characters long.");
        }
        if ($this->remainingToday($user) === 0) {
            throw new CannotAsk('You have asked as many questions as one day allows. The limit resets at midnight UTC.');
        }

        return $question;
    }

    /** The question as Claude gets it: when it was asked (for "today", "yesterday"…), then the question. */
    private function open(User $user, string $question, string $title, ?string $report = null): Conversation
    {
        $question = $this->checked($user, $question);

        return DB::transaction(function () use ($user, $question, $title, $report): Conversation {
            $conversation = Conversation::query()->create(['user_id' => $user->getKey(), 'title' => $title]);
            $this->append($conversation, $question, $report);

            return $conversation;
        });
    }

    private function append(Conversation $conversation, string $question, ?string $report = null): void
    {
        $now = CarbonImmutable::now('UTC');
        $conversation->messages()->create([
            'role' => 'user',
            'content' => [
                ['type' => 'text', 'text' => 'Asked on '.$now->format('l j F Y, H:i').' UTC.'],
                ['type' => 'text', 'text' => $question],
            ],
            'meta' => array_filter(['kind' => Message::QUESTION, 'question' => $question, 'report' => $report]),
        ]);
        $conversation->forceFill(['status' => Conversation::WORKING, 'steps' => 0, 'error' => null])->save();
        $conversation->touch();
    }

    /** @param  list<array<string, mixed>>  $calls */
    private function runLookups(Conversation $conversation, User $user, array $calls): void
    {
        $ran = [];
        foreach ($calls as $call) {
            $input = is_array($call['input'] ?? null) ? $call['input'] : [];
            $ran[] = ['call' => $call, 'result' => $this->tools->run((string) ($call['name'] ?? ''), $input, $user)];
        }
        $this->storeResults($conversation, $ran);
    }

    /**
     * Every result in one message, in the order of the calls (the API wants them together).
     *
     * @param  list<array{call: array<string, mixed>, result: array{content: string, is_error: bool}}>  $ran
     */
    private function storeResults(Conversation $conversation, array $ran): void
    {
        $conversation->messages()->create([
            'role' => 'user',
            'content' => array_map(fn (array $r): array => [
                'type' => 'tool_result',
                'tool_use_id' => (string) $r['call']['id'],
                'content' => $r['result']['content'],
                'is_error' => $r['result']['is_error'],
            ], $ran),
            'meta' => [
                'kind' => Message::TOOL_RESULTS,
                'lookups' => array_map(function (array $r): array {
                    $name = (string) ($r['call']['name'] ?? '');
                    $input = is_array($r['call']['input'] ?? null) ? $r['call']['input'] : [];
                    $tool = $this->tools->find($name);

                    return [
                        'name' => $name,
                        'input' => $input,
                        'label' => $tool?->label($input) ?? $name,
                        'error' => $r['result']['is_error'],
                    ];
                }, $ran),
            ],
        ]);
    }

    /**
     * Claude's last reply ended the question (an answer, a refusal, a cut-off).
     *
     * @param  list<array<string, mixed>>  $calls  lookups the reply asked for
     */
    private function settle(Conversation $conversation, User $user, array $calls, ?string $stopReason): void
    {
        // A reply cut off mid-call still owes each call a result, or the next question is refused.
        if ($calls !== []) {
            $this->storeResults($conversation, array_map(fn (array $call): array => [
                'call' => $call,
                'result' => ['content' => 'Not run: the reply was cut off before this lookup could run.', 'is_error' => true],
            ], $calls));
        }

        $this->finish($conversation, $user, match ($stopReason) {
            'refusal' => 'declined',
            'max_tokens' => 'cut_short',
            default => 'answered',
        });
    }

    /** The question is over: answered, declined, cut short or failed. Logged once in the audit log. */
    private function finish(Conversation $conversation, User $user, string $outcome, ?string $error = null): void
    {
        $conversation->forceFill([
            'status' => $error === null ? Conversation::IDLE : Conversation::FAILED,
            'error' => $error === null ? null : Str::limit($error, 490),
        ])->save();

        // What this question asked and looked up: everything since it was asked.
        $since = $conversation->messages()->reorder()->where('meta->kind', Message::QUESTION)->max('id');
        $messages = $conversation->messages()->where('id', '>=', (int) $since)->get();
        $question = $messages->first(fn (Message $m): bool => $m->kind() === Message::QUESTION);
        $lookups = $messages
            ->filter(fn (Message $m): bool => $m->kind() === Message::TOOL_RESULTS)
            ->flatMap(fn (Message $m): array => array_map(
                fn (array $l): array => ['lookup' => $l['name'] ?? null, 'input' => $l['input'] ?? [], 'refused' => (bool) ($l['error'] ?? false)],
                (array) ($m->meta['lookups'] ?? []),
            ))
            ->values()
            ->all();

        $this->audit->record('asked_assistant', changes: array_filter([
            'question' => $question?->meta['question'] ?? null,
            'report' => $question?->meta['report'] ?? null,
            'outcome' => $outcome,
            'lookups' => $lookups,
            'steps' => $conversation->steps,
            'error' => $error,
        ], fn (mixed $v): bool => $v !== null && $v !== []), actor: $user, target: [
            'type' => 'Assistant chat',
            'id' => (string) $conversation->getKey(),
            'label' => $conversation->title,
        ]);
    }

    /** Held while a step runs (or a chat is deleted), so the two never overlap. */
    private static function lockKey(Conversation $conversation): string
    {
        return 'assistant:conversation:'.$conversation->getKey();
    }

    private function assertOwner(Conversation $conversation, User $user): void
    {
        abort_unless((int) $conversation->user_id === (int) $user->getKey(), 404);
    }
}
