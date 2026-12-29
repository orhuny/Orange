<?php

declare(strict_types=1);

use App\Domain\Assistant\AssistantModel;
use App\Domain\Assistant\AssistantUnavailable;
use App\Domain\Assistant\ClaudeAssistantModel;
use App\Domain\Assistant\Provider;
use App\Filament\Pages\AssistantPage;
use App\Models\User;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Livewire\Livewire;
use Psr\Http\Message\RequestInterface;

use function Pest\Laravel\actingAs;

/*
 * What ClaudeAssistantModel actually sends, for each provider: caught by a mocked HTTP client,
 * so nothing leaves the machine.
 */

beforeEach(function (): void {
    config([
        'assistant.max_retries' => 0,
        'assistant.providers.anthropic.api_key' => 'sk-ant-test',
        'assistant.providers.anthropic.model' => 'claude-opus-5-5',
        // Else the SDK takes ANTHROPIC_BASE_URL from the environment, if the machine sets one.
        'assistant.providers.anthropic.base_url' => 'https://api.anthropic.com',
        'assistant.providers.openrouter.api_key' => 'sk-or-test',
        'assistant.providers.openrouter.model' => 'anthropic/claude-opus-5.5',
        'assistant.providers.openrouter.base_url' => 'https://openrouter.ai/api',
    ]);
    $this->sent = [];
});

/** The model, its replies queued on a fake HTTP client that records each request in $this->sent. */
function aiModel(object $test, Response ...$replies): ClaudeAssistantModel
{
    $stack = HandlerStack::create(new MockHandler($replies));
    $stack->push(Middleware::history($test->sent));

    return new ClaudeAssistantModel(Provider::current(), new Guzzle(['handler' => $stack]));
}

function aiReply(string $model, string $text = "Yesterday's GGR was €1,200."): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
        'id' => 'msg_01',
        'type' => 'message',
        'role' => 'assistant',
        'model' => $model,
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => 'end_turn',
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 1200, 'output_tokens' => 40, 'cache_read_input_tokens' => 900, 'cache_creation_input_tokens' => 0],
    ]));
}

function aiAsk(ClaudeAssistantModel $model): array
{
    return $model->reply(
        [['type' => 'text', 'text' => 'You answer from lookups.', 'cache_control' => ['type' => 'ephemeral']]],
        [['role' => 'user', 'content' => [['type' => 'text', 'text' => "What was yesterday's GGR?"]]]],
        [],
    );
}

/** @return array{0: RequestInterface, 1: array<string, mixed>} */
function aiSent(object $test, int $i = 0): array
{
    /** @var RequestInterface $request */
    $request = $test->sent[$i]['request'];

    return [$request, json_decode((string) $request->getBody(), true)];
}

it('sends OpenRouter the same Messages request, with its key as a bearer token', function (): void {
    config(['assistant.provider' => 'openrouter']);

    $reply = aiAsk(aiModel($this, aiReply('anthropic/claude-opus-5.5')));

    [$request, $body] = aiSent($this);
    expect((string) $request->getUri())->toStartWith('https://openrouter.ai/api/v1/messages')
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer sk-or-test')
        ->and($request->hasHeader('x-api-key'))->toBeFalse()
        ->and($body['model'])->toBe('anthropic/claude-opus-5.5')
        ->and($body['thinking'])->toBe(['type' => 'adaptive'])
        ->and($body['cache_control'])->toBe(['type' => 'ephemeral'])
        ->and($body['system'][0]['cache_control'])->toBe(['type' => 'ephemeral'])
        // Only providers that don't keep or train on what they're sent.
        ->and($body['provider'])->toBe(['data_collection' => 'deny'])
        // Anthropic's own refusal fallback stays off: OpenRouter may route to another host.
        ->and($body)->not->toHaveKey('fallbacks')
        ->and($request->getHeaderLine('anthropic-beta'))->not->toContain('server-side-fallback');

    expect($reply['content'])->toBe([['type' => 'text', 'text' => "Yesterday's GGR was €1,200."]])
        ->and($reply['stop_reason'])->toBe('end_turn')
        ->and($reply['model'])->toBe('anthropic/claude-opus-5.5')
        ->and($reply['usage']['cache_read_input_tokens'])->toBe(900)
        ->and($reply['refusal'])->toBeNull();
});

it('sends another model on OpenRouter only the plain Messages API', function (): void {
    config(['assistant.provider' => 'openrouter', 'assistant.providers.openrouter.model' => 'openai/gpt-4o-mini']);
    $strictTool = [
        'name' => 'bet_totals',
        'description' => 'Count bets.',
        'input_schema' => ['type' => 'object', 'properties' => ['from' => ['type' => 'string'], 'group_by' => ['type' => 'string']], 'required' => ['from'], 'additionalProperties' => false],
        'strict' => true,
    ];

    aiModel($this, aiReply('openai/gpt-4o-mini'))->reply(
        [['type' => 'text', 'text' => 'You answer from lookups.', 'cache_control' => ['type' => 'ephemeral']]],
        [
            ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'How many bets?']]],
            // A chat Claude started before the provider was switched.
            ['role' => 'assistant', 'content' => [
                ['type' => 'thinking', 'thinking' => 'Look it up.', 'signature' => 'c2ln'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'bet_totals', 'input' => ['from' => '2026-12-01']],
            ]],
            ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '{"bets":3}']]],
        ],
        [$strictTool],
    );

    [, $body] = aiSent($this);
    // OpenAI's strict mode rejects optional fields, which Claude's allows.
    expect($body['tools'][0])->not->toHaveKey('strict')
        ->and($body['tools'][0]['input_schema']['required'])->toBe(['from'])
        ->and($body)->not->toHaveKeys(['thinking', 'output_config', 'cache_control', 'fallbacks'])
        ->and($body['system'][0])->toBe(['type' => 'text', 'text' => 'You answer from lookups.'])
        ->and(array_column($body['messages'][1]['content'], 'type'))->toBe(['tool_use'])
        ->and($body['provider'])->toBe(['data_collection' => 'deny']);
});

it('names the model that failed', function (): void {
    config(['assistant.provider' => 'openrouter', 'assistant.providers.openrouter.model' => 'openai/gpt-4o-mini']);
    $failure = new Response(400, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Invalid schema']]));

    expect(fn () => aiAsk(aiModel($this, $failure)))->toThrow(AssistantUnavailable::class, 'The question could not be sent to openai/gpt-4o-mini.');
});

it('sends Anthropic the request with its API key and the refusal fallback', function (): void {
    config(['assistant.provider' => 'anthropic']);

    aiAsk(aiModel($this, aiReply('claude-opus-5-5')));

    [$request, $body] = aiSent($this);
    expect((string) $request->getUri())->toStartWith('https://api.anthropic.com/v1/messages')
        // This SDK sends an API key as a bearer token too.
        ->and($request->getHeaderLine('Authorization'))->toBe('Bearer sk-ant-test')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body['fallbacks'])->toBe('default')
        ->and($request->getHeaderLine('anthropic-beta'))->toContain('server-side-fallback-2026-07-01')
        ->and($body)->not->toHaveKey('provider');
});

it('says which key is missing without calling anyone', function (): void {
    config(['assistant.provider' => 'openrouter', 'assistant.providers.openrouter.api_key' => '  ']);

    expect(fn () => aiAsk(aiModel($this)))->toThrow(AssistantUnavailable::class, 'no OpenRouter API key is set. An admin needs to set OPENROUTER_API_KEY.');
    expect($this->sent)->toBeEmpty();
});

it('refuses an unknown provider without calling anyone', function (): void {
    config(['assistant.provider' => 'openai']);

    expect(fn () => aiAsk(aiModel($this)))->toThrow(AssistantUnavailable::class, 'ASSISTANT_PROVIDER must be "anthropic" or "openrouter"');
    expect($this->sent)->toBeEmpty();
});

it("tells the user about the provider's account when it can't be used", function (int $status, string $error, string $message): void {
    config(['assistant.provider' => 'openrouter']);
    $failure = new Response($status, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => $error, 'message' => 'nope']]));

    expect(fn () => aiAsk(aiModel($this, $failure)))->toThrow(AssistantUnavailable::class, $message);
})->with([
    'no credits' => [402, 'payment_required', "The assistant's OpenRouter account can't be used right now (credits, billing or permissions)."],
    'wrong key' => [401, 'authentication_error', 'its OpenRouter API key is missing or wrong. An admin needs to set OPENROUTER_API_KEY.'],
    'overloaded' => [529, 'overloaded_error', 'Claude is busy right now.'],
]);

it('is what the app uses for the configured provider', function (): void {
    config(['assistant.provider' => 'openrouter']);

    expect(app(AssistantModel::class))->toBeInstanceOf(ClaudeAssistantModel::class)
        ->and(Provider::current()->isOpenRouter())->toBeTrue();
});

it('tells panel users where the totals go', function (string $provider, string $model, string $label): void {
    config(['assistant.provider' => $provider, "assistant.providers.{$provider}.model" => $model]);
    actingAs(User::factory()->withRole('Viewer')->create());

    Livewire::test(AssistantPage::class)->assertSee("Only totals are sent to {$label}: never a player", false);
})->with([
    'anthropic' => ['anthropic', 'claude-opus-5-5', 'Claude (Anthropic)'],
    'openrouter' => ['openrouter', 'anthropic/claude-opus-5.5', 'Claude (Anthropic) via OpenRouter'],
    'openrouter, another model' => ['openrouter', 'openai/gpt-5', 'openai/gpt-5 via OpenRouter'],
]);
