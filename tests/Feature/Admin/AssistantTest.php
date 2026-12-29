<?php

declare(strict_types=1);

use App\Domain\Assistant\Assistant;
use App\Domain\Assistant\AssistantModel;
use App\Domain\Assistant\CannotAsk;
use App\Domain\Assistant\Models\Conversation;
use App\Domain\Assistant\Models\Message;
use App\Domain\Assistant\Prompt;
use App\Domain\Assistant\Tools\ToolBox;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Models\OperatorGameLimit;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Pages\AssistantPage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\FakeAssistantModel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $this->claude = new FakeAssistantModel;
    app()->instance(AssistantModel::class, $this->claude);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function aiUser(string $role = 'Super Admin', ?Operator $operator = null): User
{
    $user = User::factory()->withRole($role)->create(['operator_id' => $operator?->id]);
    actingAs($user);

    return $user;
}

/** A settled bet by a player whose id must never reach Claude. */
function aiBet(Operator $operator, Game $game, string $stake, string $payout, string $at = '2026-12-14 10:00:00', string $currency = 'EUR'): Bet
{
    $player = Player::factory()->create(['operator_id' => $operator->id, 'currency' => $currency, 'external_player_id' => 'SECRET-PLAYER-'.fake()->unique()->numberBetween(1000, 9999)]);
    $won = bccomp($payout, '0', 8) > 0;

    return Bet::factory()->create([
        'operator_id' => $operator->id,
        'player_id' => $player->id,
        'game_id' => $game->id,
        'round_id' => null,
        'amount' => $stake,
        'currency' => $currency,
        'status' => $won ? BetStatus::Won : BetStatus::Lost,
        'multiplier' => $won ? bcdiv($payout, $stake, 4) : '0',
        'payout_amount' => $payout,
        'placed_at' => $at,
        'settled_at' => $at,
    ]);
}

/** @return array<string, mixed> */
function aiRun(string $tool, array $input, User $user): array
{
    $result = app(ToolBox::class)->run($tool, $input, $user);
    expect($result['is_error'])->toBeFalse($result['content']);

    return json_decode($result['content'], true);
}

it('answers in steps: Claude asks for a lookup, gets its totals, then answers; logged once', function (): void {
    $user = aiUser();
    $operator = Operator::factory()->create(['name' => 'Acme Casino']);
    $game = Game::factory()->create(['name' => 'Trident']);
    aiBet($operator, $game, '10', '0');
    aiBet($operator, $game, '5', '12.5');

    $first = [FakeAssistantModel::thinking(), FakeAssistantModel::text('Let me look.'),
        FakeAssistantModel::call('toolu_1', 'financial_totals', ['group_by' => 'game', 'from' => '2026-12-14', 'until' => '2026-12-14'])];
    $this->claude->willReply($first, 'tool_use')->willReply([FakeAssistantModel::text('Trident made **2.50 EUR** GGR.')]);

    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, "What was yesterday's GGR?");

    expect($conversation->status)->toBe(Conversation::WORKING)
        ->and($assistant->step($conversation, $user))->toBe(Assistant::MORE)
        ->and($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($conversation->refresh()->status)->toBe(Conversation::IDLE);

    // The second request replays the first reply exactly (thinking block included), then the lookup's result.
    [$question, $reply, $results] = $this->claude->requests[1]['messages'];
    expect($question['content'][0]['text'])->toBe('Asked on Tuesday 15 December 2026, 12:00 UTC.')
        ->and($question['content'][1]['text'])->toBe("What was yesterday's GGR?")
        ->and($reply)->toBe(['role' => 'assistant', 'content' => $first])
        ->and($results['content'][0])->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'is_error' => false]);

    $totals = json_decode($results['content'][0]['content'], true);
    expect($totals['rows'][0])->toMatchArray(['game' => 'Trident', 'currency' => 'EUR', 'bets' => 2, 'stake' => '15.00', 'wins' => '12.50', 'ggr' => '2.50', 'rtp_percent' => '83.33']);

    $transcript = $assistant->transcript($conversation);
    expect(array_column($transcript, 'type'))->toBe(['question', 'answer', 'lookups', 'answer'])
        ->and($transcript[2]['lookups'][0]['label'])->toBe('Financial by game, 14 Dec 2026')
        ->and($transcript[3]['html'])->toContain('<strong>2.50 EUR</strong>');

    $log = AuditLog::query()->where('action', 'asked_assistant')->sole();
    $changes = json_decode((string) $log->getRawOriginal('changes'), true);
    expect($log->getAttribute('actor_id'))->toBe($user->id)
        ->and($changes['question'])->toBe("What was yesterday's GGR?")
        ->and($changes['outcome'])->toBe('answered')
        ->and($changes['lookups'][0]['lookup'])->toBe('financial_totals');
});

it('never hands Claude a player, a player id or a single bet', function (): void {
    $user = aiUser();
    $operator = Operator::factory()->create();
    $game = Game::factory()->create();
    $bets = [aiBet($operator, $game, '10', '0'), aiBet($operator, $game, '5', '500'), aiBet($operator, $game, '7', '0', currency: 'USD')];
    // A win the wallet hasn't confirmed: the reconciliation page lists it with its player.
    WalletTransaction::factory()->create([
        'operator_id' => $operator->id, 'player_id' => $bets[1]->player_id, 'bet_id' => $bets[1]->id,
        'type' => WalletTransactionType::Credit, 'amount' => '500', 'currency' => 'EUR',
        'operator_callback_status' => WalletCallbackStatus::Failed, 'idempotency_key' => 'payout:'.$bets[1]->id,
    ]);

    $period = ['from' => '2026-12-01', 'until' => '2026-12-15'];
    $outputs = [];
    foreach (['total', 'day', 'month', 'operator', 'game'] as $group) {
        $outputs[] = aiRun('financial_totals', [...$period, 'group_by' => $group], $user);
    }
    foreach (['total', 'day', 'operator', 'game'] as $group) {
        $outputs[] = aiRun('bet_totals', [...$period, 'group_by' => $group], $user);
    }
    $outputs[] = aiRun('bet_totals', [...$period, 'min_multiplier' => 50], $user);
    $outputs[] = aiRun('wallet_reconciliation', $period, $user);
    $outputs[] = aiRun('game_settings', ['game' => $game->code], $user);
    $outputs[] = aiRun('list_operators', [], $user);
    $outputs[] = aiRun('audit_totals', $period, $user);

    $json = json_encode($outputs);
    expect($json)->not->toContain('SECRET-PLAYER');
    foreach ($bets as $bet) {
        expect($json)->not->toContain('"'.$bet->player_id.'"')
            ->and($json)->not->toContain($bet->idempotency_key);
    }

    // The totals are still there.
    expect($outputs[0]['totals'])->toHaveCount(2)
        ->and($outputs[9]['rows'][0]['by_status']['won'])->toBe(1)
        ->and($outputs[10]['up_to_period_end']['credits_and_rollbacks_unconfirmed'])->toBe(1);

    // Grouping by player is not on offer at all.
    $financial = collect(app(ToolBox::class)->definitions())->firstWhere('name', 'financial_totals');
    expect($financial['input_schema']['properties']['group_by']['enum'])->not->toContain('player');
});

it("keeps an operator's staff to their own operator", function (): void {
    $mine = Operator::factory()->create(['name' => 'Mine']);
    $theirs = Operator::factory()->create(['name' => 'Theirs']);
    $game = Game::factory()->create();
    aiBet($mine, $game, '10', '0');
    aiBet($theirs, $game, '99', '0');
    $user = aiUser('Operator Viewer', $mine);

    $byOperator = aiRun('financial_totals', ['group_by' => 'operator', 'from' => '2026-12-14'], $user);
    expect(array_column($byOperator['rows'], 'operator'))->toBe(['Mine'])
        ->and($byOperator['totals'][0]['stake'])->toBe('10.00');

    $refused = app(ToolBox::class)->run('financial_totals', ['operator' => 'Theirs'], $user);
    expect($refused['is_error'])->toBeTrue()
        ->and($refused['content'])->toContain('only see your own operator');

    expect(array_column(aiRun('list_operators', [], $user)['operators'], 'name'))->toBe(['Mine'])
        ->and(aiRun('wallet_reconciliation', ['from' => '2026-12-14'], $user)['filters'])->toBe(['operator' => 'Mine']);
});

it("gives an operator's staff the limits their players play with", function (): void {
    $mine = Operator::factory()->create();
    $game = Game::factory()->create(['name' => 'Trident', 'code' => 'trident']);
    GameLimit::factory()->create(['game_id' => $game->id, 'currency' => 'EUR', 'min_bet' => '0.1', 'max_bet' => '100', 'max_win' => '10000']);
    $access = OperatorGame::factory()->create(['operator_id' => $mine->id, 'game_id' => $game->id]);
    OperatorGameLimit::factory()->create(['operator_game_id' => $access->id, 'currency' => 'EUR', 'max_bet' => '20']);

    $settings = aiRun('game_settings', ['game' => 'Trident'], aiUser('Operator Viewer', $mine));
    expect($settings['limits'][0])->toMatchArray(['currency' => 'EUR', 'min_bet' => '0.10', 'max_bet' => '20.00', 'max_win' => '10000.00'])
        ->and($settings)->not->toHaveKey('access')
        ->and($settings['rtp_target_percent'])->toEqual(97.0);

    expect(aiRun('game_settings', ['game' => 'trident'], aiUser())['limits'][0]['max_bet'])->toBe('100.00');
});

it("refuses lookups the user's role doesn't allow, and tells Claude which ones it does", function (): void {
    $user = aiUser('Support');

    $refused = app(ToolBox::class)->run('financial_totals', [], $user);
    expect($refused['is_error'])->toBeTrue()
        ->and($refused['content'])->toContain('reports.view')
        ->and(app(ToolBox::class)->allowedFor($user))->not->toContain('financial_totals')
        ->and(app(ToolBox::class)->allowedFor($user))->toContain('bet_totals', 'wallet_reconciliation');

    $system = app(Prompt::class)->for($user);
    expect($system[0]['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($system[1]['text'])->toContain('bet_totals')->not->toContain('financial_totals')
        ->and($system[1]['text'])->not->toContain($user->email);
});

it('turns bad lookup input into an error Claude can fix', function (): void {
    $user = aiUser();

    foreach ([
        ['financial_totals', ['from' => 'last week'], 'YYYY-MM-DD'],
        ['financial_totals', ['group_by' => 'player'], 'must be one of'],
        ['financial_totals', ['from' => '2020-01-01', 'until' => '2026-12-15'], 'at most'],
        ['financial_totals', ['operator' => 'Nobody'], 'No operator is called'],
        ['bet_totals', ['game' => 'No Such Game'], 'No game you can see'],
        ['bet_totals', ['min_multiplier' => -3], 'above 0'],
        ['nonexistent', [], 'no lookup called'],
    ] as [$tool, $input, $error]) {
        $result = app(ToolBox::class)->run($tool, $input, $user);
        expect($result['is_error'])->toBeTrue()->and($result['content'])->toContain($error);
    }
});

it('offers Claude strict, well-formed lookups', function (): void {
    $definitions = app(ToolBox::class)->definitions();
    $json = json_decode((string) json_encode($definitions), true);

    expect(array_column($definitions, 'name'))->toBe(['financial_totals', 'bet_totals', 'wallet_reconciliation', 'game_settings', 'list_operators', 'audit_totals']);
    foreach ($json as $definition) {
        expect($definition['strict'])->toBeTrue()
            ->and($definition['input_schema']['type'])->toBe('object')
            ->and($definition['input_schema']['additionalProperties'])->toBeFalse()
            ->and(strlen($definition['description']))->toBeGreaterThan(40);
    }
    // No input at all is still an object.
    expect(json_encode($definitions[4]['input_schema']['properties']))->toBe('{}');
});

it('sends a lookup called with no input back as an object', function (): void {
    $user = aiUser();
    Operator::factory()->create();
    $this->claude->willReply([FakeAssistantModel::call('toolu_1', 'list_operators', [])], 'tool_use')
        ->willReply([FakeAssistantModel::text('One operator.')]);

    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Which operators are there?');
    $assistant->step($conversation, $user);
    $assistant->step($conversation, $user);

    expect($this->claude->requests[1]['messages'][1]['content'][0]['input'])->toBeInstanceOf(stdClass::class)
        ->and($this->claude->requests[1]['json'])->toContain('"input":{}');
});

it('still owes a result to a lookup cut off mid-reply, so the next question goes through', function (): void {
    $user = aiUser();
    $this->claude->willReply([FakeAssistantModel::text('Checking'), FakeAssistantModel::call('toolu_9', 'bet_totals', ['group_by' => 'day'])], 'max_tokens')
        ->willReply([FakeAssistantModel::text('Here you go.')]);

    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Bets per day?');
    expect($assistant->step($conversation, $user))->toBe(Assistant::DONE);

    $last = $conversation->messages()->get()->last();
    expect($last->kind())->toBe(Message::TOOL_RESULTS)
        ->and($last->content[0])->toMatchArray(['tool_use_id' => 'toolu_9', 'is_error' => true])
        ->and($assistant->transcript($conversation)[1]['note'])->toContain('cut short');

    $assistant->ask($conversation, $user, 'Shorter please.');
    expect($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($this->claude->requests[1]['messages'])->toHaveCount(4);
});

it('gives up on a question that needs too many lookups', function (): void {
    config(['assistant.max_steps' => 2]);
    $user = aiUser();
    $this->claude->willReply([FakeAssistantModel::call('a', 'list_operators')], 'tool_use')
        ->willReply([FakeAssistantModel::call('b', 'list_operators')], 'tool_use');

    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Loop forever');

    expect($assistant->step($conversation, $user))->toBe(Assistant::MORE)
        ->and($assistant->step($conversation, $user))->toBe(Assistant::MORE)
        ->and($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($this->claude->requests)->toHaveCount(2)
        ->and($conversation->refresh()->status)->toBe(Conversation::FAILED)
        ->and($conversation->error)->toContain('narrower question');
});

it('shows why Claude could not answer, and tries again from where it stopped', function (): void {
    $user = aiUser();
    $this->claude->willFail('Claude is busy right now. Try again in a moment.')->willReply([FakeAssistantModel::text('Now it works.')]);

    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Hello?');
    expect($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($conversation->refresh()->status)->toBe(Conversation::FAILED)
        ->and($conversation->error)->toBe('Claude is busy right now. Try again in a moment.');

    $assistant->retry($conversation, $user);
    expect($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($conversation->refresh()->status)->toBe(Conversation::IDLE)
        ->and($this->claude->requests[1]['messages'])->toHaveCount(1);
});

it('carries on after a request died between a reply and its lookups', function (): void {
    $user = aiUser();
    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Operators?');
    $conversation->messages()->create(['role' => 'assistant', 'content' => [FakeAssistantModel::call('toolu_1', 'list_operators')], 'meta' => ['kind' => Message::REPLY, 'stop_reason' => 'tool_use']]);

    expect($assistant->step($conversation, $user))->toBe(Assistant::MORE)
        ->and($this->claude->requests)->toBe([])
        ->and($conversation->messages()->get()->last()->kind())->toBe(Message::TOOL_RESULTS);
});

it('owes a result to a cut-off lookup even when the request died before storing it', function (): void {
    $user = aiUser();
    $assistant = app(Assistant::class);
    $conversation = $assistant->start($user, 'Operators?');
    $conversation->messages()->create(['role' => 'assistant', 'content' => [FakeAssistantModel::call('toolu_2', 'list_operators')], 'meta' => ['kind' => Message::REPLY, 'stop_reason' => 'max_tokens']]);

    expect($assistant->step($conversation, $user))->toBe(Assistant::DONE)
        ->and($conversation->refresh()->status)->toBe(Conversation::IDLE)
        ->and($conversation->messages()->get()->last()->content[0])->toMatchArray(['tool_use_id' => 'toolu_2', 'is_error' => true]);
});

it('limits how many questions a user asks a day, and how long they are', function (): void {
    config(['assistant.daily_questions' => 1]);
    $user = aiUser();
    $assistant = app(Assistant::class);

    expect(fn () => $assistant->start($user, str_repeat('x', 2001)))->toThrow(CannotAsk::class, 'at most 2000')
        ->and(fn () => $assistant->start($user, '   '))->toThrow(CannotAsk::class);

    $assistant->start($user, 'One');
    expect($assistant->remainingToday($user))->toBe(0)
        ->and(fn () => $assistant->start($user, 'Two'))->toThrow(CannotAsk::class, 'midnight UTC');
});

it("keeps each user's chats to themselves", function (): void {
    $owner = aiUser();
    $conversation = app(Assistant::class)->start($owner, 'Mine');
    $other = aiUser('Admin');

    expect(fn () => app(Assistant::class)->step($conversation, $other))->toThrow(NotFoundHttpException::class);

    Livewire::test(AssistantPage::class)
        ->call('open', $conversation->id)
        ->assertSet('conversationId', null)
        ->assertDontSee('Mine');
});

it('is open to every panel user, operator staff included', function (string $role, bool $operatorUser): void {
    aiUser($role, $operatorUser ? Operator::factory()->create() : null);

    get('/admin/assistant')->assertOk()->assertSee('What would you like to know?');
})->with([
    'viewer' => ['Viewer', false],
    'support' => ['Support', false],
    'operator viewer' => ['Operator Viewer', true],
]);

it('is hidden when switched off', function (): void {
    config(['assistant.enabled' => false]);
    aiUser();

    get('/admin/assistant')->assertForbidden();
});

it('answers on the page: send, then step until done', function (): void {
    aiUser();
    $this->claude->willReply([FakeAssistantModel::text('There are **no** operators yet.')]);

    Livewire::test(AssistantPage::class)
        ->set('question', 'How many operators?')
        ->call('send')
        ->assertSet('working', true)
        ->assertSet('question', '')
        ->assertDispatched('assistant-working')
        ->call('step')
        ->assertSet('working', false)
        ->assertSee('How many operators?')
        ->assertSeeHtml('<strong>no</strong>');

    expect(Conversation::query()->sole()->title)->toBe('How many operators?');
});

it('escapes any HTML in an answer', function (): void {
    expect(Assistant::markdown('<script>alert(1)</script> and [x](javascript:alert(1)) <img src=x onerror=alert(1)>'))
        ->not->toContain('<script')
        ->not->toContain('<img')
        ->not->toContain('href="javascript');
});

it('deletes a chat with its messages, and logs it', function (): void {
    $user = aiUser('Viewer');
    $this->claude->willReply([FakeAssistantModel::text('Hello.')]);
    $assistant = app(Assistant::class);
    $chat = $assistant->start($user, 'Hi there');
    $assistant->step($chat, $user);
    $other = $assistant->start($user, 'Second chat');

    Livewire::test(AssistantPage::class, ['conversationId' => $chat->id])
        ->call('deleteChat', $chat->id)
        ->assertSet('conversationId', null)
        ->assertDontSee('Hi there');

    expect(Conversation::query()->find($chat->id))->toBeNull()
        ->and(Message::query()->where('conversation_id', $chat->id)->count())->toBe(0)
        ->and(Conversation::query()->find($other->id))->not->toBeNull();

    $log = AuditLog::query()->where('action', 'deleted_assistant_chat')->sole();
    expect($log->getAttribute('target_label'))->toBe('Hi there')
        ->and(json_decode((string) $log->getRawOriginal('changes'), true))->toBe(['questions' => 1]);
});

it("can't delete someone else's chat", function (): void {
    $owner = User::factory()->withRole('Viewer')->create();
    $chat = app(Assistant::class)->start($owner, 'Mine');
    $intruder = aiUser('Viewer');

    Livewire::test(AssistantPage::class)->call('deleteChat', $chat->id);

    expect(Conversation::query()->find($chat->id))->not->toBeNull()
        ->and(fn () => app(Assistant::class)->delete($chat, $intruder))->toThrow(NotFoundHttpException::class);
});

it('keeps a chat whose answer is being written right now', function (): void {
    $user = aiUser('Viewer');
    $assistant = app(Assistant::class);
    $busy = $assistant->start($user, 'Being answered');
    $done = $assistant->start($user, 'Answered');
    $lock = Cache::lock('assistant:conversation:'.$busy->id, 60);
    $lock->get();

    expect($assistant->delete($busy, $user))->toBeFalse();
    Livewire::test(AssistantPage::class)->call('deleteAllChats');
    $lock->release();

    expect(Conversation::query()->pluck('id')->all())->toBe([$busy->id])
        ->and($done->fresh())->toBeNull();
});

it("deletes all of a user's chats, and no one else's", function (): void {
    $other = User::factory()->withRole('Viewer')->create();
    $theirs = app(Assistant::class)->start($other, 'Theirs');
    $user = aiUser('Viewer');
    app(Assistant::class)->start($user, 'One');
    app(Assistant::class)->start($user, 'Two');

    Livewire::test(AssistantPage::class)
        ->assertSee('Delete all chats')
        ->call('deleteAllChats')
        ->assertDontSee('Delete all chats');

    expect(Conversation::query()->pluck('id')->all())->toBe([$theirs->id])
        ->and(AuditLog::query()->where('action', 'deleted_assistant_chat')->count())->toBe(2);
});
