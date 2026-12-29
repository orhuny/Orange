<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Assistant\Assistant;
use App\Domain\Assistant\CannotAsk;
use App\Domain\Assistant\Models\AssistantReport;
use App\Domain\Assistant\Models\Conversation;
use App\Domain\Assistant\Provider;
use App\Filament\Resources\AssistantReportResource;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * The assistant: every panel user can ask it about the platform's figures. It answers from
 * read-only, totals-only lookups limited by the user's own permissions and operator
 * (App\Domain\Assistant). Each user sees only their own chats.
 *
 * A question is answered in steps: send() stores it, then the page calls step() again and again
 * (one call to Claude each) until the answer is in. See resources/views/filament/assistant.blade.php.
 */
class AssistantPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $navigationLabel = 'Assistant';

    protected static ?string $title = 'Assistant';

    protected static ?string $slug = 'assistant';

    // Right after the dashboard.
    protected static ?int $navigationSort = -1;

    protected string $view = 'filament.assistant';

    #[Url(as: 'chat')]
    public ?int $conversationId = null;

    public string $question = '';

    /** A question is being answered: the page keeps calling step(). */
    public bool $working = false;

    /** The last step found another one running (a second tab): wait a moment before the next. */
    public bool $busy = false;

    public static function canAccess(): bool
    {
        return Assistant::enabled() && auth()->user() instanceof User;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getSubheading(): string
    {
        return 'Ask about GGR, RTP, bets, wallet reconciliation, game settings or the panel. It sees totals only, never a single player or bet, and changes nothing.';
    }

    public function mount(): void
    {
        $this->working = $this->conversation()?->isWorking() ?? false;
        if ($this->conversation() === null) {
            $this->conversationId = null;
        }
    }

    public function send(Assistant $assistant): void
    {
        $user = $this->user();
        $conversation = $this->conversation();

        try {
            if ($conversation === null) {
                $conversation = $assistant->start($user, $this->question);
                $this->conversationId = $conversation->id;
            } else {
                $assistant->ask($conversation, $user, $this->question);
            }
        } catch (CannotAsk $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }

        $this->question = '';
        $this->working = true;
        $this->dispatch('assistant-working');
    }

    /** One step of the answer; the page calls again while $working stays true. */
    public function step(Assistant $assistant): void
    {
        $conversation = $this->conversation();
        if ($conversation === null) {
            $this->working = false;

            return;
        }

        $result = $assistant->step($conversation, $this->user());
        $this->busy = $result === Assistant::BUSY;
        $this->working = $result !== Assistant::DONE;
    }

    public function retry(Assistant $assistant): void
    {
        $conversation = $this->conversation();
        if ($conversation === null) {
            return;
        }
        $assistant->retry($conversation, $this->user());
        $this->working = true;
        $this->dispatch('assistant-working');
    }

    /** Runs a ready-made report: a new chat that asks its question. */
    public function runReport(int $id, Assistant $assistant): void
    {
        $report = AssistantReport::query()->visibleTo($this->user())->find($id);
        if ($report === null) {
            return;
        }

        try {
            $conversation = $assistant->run($this->user(), $report);
        } catch (CannotAsk $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }

        $this->conversationId = $conversation->id;
        $this->question = '';
        $this->working = true;
        $this->dispatch('assistant-working');
    }

    public function ask(string $question, Assistant $assistant): void
    {
        $this->question = $question;
        $this->send($assistant);
    }

    public function newChat(): void
    {
        $this->conversationId = null;
        $this->question = '';
        $this->working = false;
    }

    public function deleteChat(int $id, Assistant $assistant): void
    {
        $conversation = Conversation::query()->where('user_id', $this->user()->getKey())->find($id);
        if ($conversation === null) {
            return;
        }

        if (! $assistant->delete($conversation, $this->user())) {
            Notification::make()->title('This chat is still being answered. Delete it once the answer is in.')->warning()->send();

            return;
        }

        if ($this->conversationId === $id) {
            $this->newChat();
        }
        Notification::make()->title('Chat deleted')->success()->send();
    }

    public function deleteAllChats(Assistant $assistant): void
    {
        ['deleted' => $deleted, 'kept' => $kept] = $assistant->deleteAll($this->user());

        if ($this->conversation() === null) {
            $this->newChat();
        }

        $title = $deleted === 1 ? '1 chat deleted' : "{$deleted} chats deleted";
        if ($kept > 0) {
            Notification::make()->title($title)->body("{$kept} still being answered ".($kept === 1 ? 'was' : 'were').' kept.')->warning()->send();
        } else {
            Notification::make()->title($title)->success()->send();
        }
    }

    public function open(int $id): void
    {
        $this->conversationId = $id;
        $conversation = $this->conversation();
        if ($conversation === null) {
            $this->conversationId = null;

            return;
        }
        $this->working = $conversation->isWorking();
        if ($this->working) {
            $this->dispatch('assistant-working');
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $assistant = app(Assistant::class);
        $conversation = $this->conversation();
        $user = $this->user();

        return [
            'conversation' => $conversation,
            'transcript' => $conversation === null ? [] : $assistant->transcript($conversation),
            'chats' => Conversation::query()
                ->where('user_id', $user->getKey())
                ->orderByDesc('updated_at')
                ->limit(30)
                ->get(['id', 'title', 'status', 'updated_at']),
            'remaining' => $assistant->remainingToday($user),
            'sentTo' => Provider::current()->label(),
            'reports' => AssistantReport::query()->visibleTo($user)->get(['id', 'name', 'description']),
            'reportsUrl' => AssistantReportResource::canViewAny() ? AssistantReportResource::getUrl() : null,
            'suggestions' => [
                "What was yesterday's GGR per currency?",
                'Which games are furthest from their target RTP this month?',
                'How many bets of 100× or more were won this week, per game?',
                'Are any wallet credits still unconfirmed?',
            ],
        ];
    }

    /** The open chat, only ever one of the signed-in user's own. */
    private function conversation(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return Conversation::query()->where('user_id', $this->user()->getKey())->find($this->conversationId);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
