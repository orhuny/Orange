<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use Anthropic\Beta\Messages\BetaRefusalStopDetails;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\PaymentRequiredException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;
use Psr\Http\Client\ClientInterface;

/**
 * Claude, through Anthropic's PHP SDK (Messages API), served by Anthropic or by OpenRouter
 * (see Provider).
 *
 * - Adaptive thinking at the configured effort.
 * - Caching: the system prompt's fixed part carries its own breakpoint (shared by every user),
 *   and the top-level one caches the conversation so far for the next step.
 * - Anthropic: the server-side refusal fallback is on: if Claude declines a request, the API
 *   retries it on another model within the same call, instead of the question simply stopping.
 * - OpenRouter: the key goes as a bearer token, and requests may only be routed to providers
 *   that don't store or train on what they're sent.
 * - Another model family through OpenRouter (openai/gpt-4o-mini…): the plain Messages API only,
 *   without Claude's own features (see reply()).
 */
final class ClaudeAssistantModel implements AssistantModel
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** @param  ClientInterface|null  $transporter  tests only: the HTTP client the SDK sends through */
    public function __construct(
        private readonly Provider $provider,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function reply(array $system, array $messages, array $tools): array
    {
        $options = ['maxRetries' => (int) config('assistant.max_retries', 1)];
        if ($this->transporter === null) {
            // The SDK only times out the HTTP client it finds itself.
            $options['timeout'] = (float) config('assistant.timeout', 90);
        }

        try {
            $client = $this->client();

            if ($this->provider->isOpenRouter()) {
                $options['extraBodyParams'] = ['provider' => ['data_collection' => 'deny']];
            }

            if (! $this->provider->isClaude()) {
                // Another family through OpenRouter (openai/…, google/…): the plain Messages API.
                // Thinking, effort and cache breakpoints are Claude's own. Claude's strict schemas
                // allow optional fields, which OpenAI's strict mode rejects, so the tools go
                // without it.
                $message = $client->beta->messages->create(
                    maxTokens: (int) config('assistant.max_tokens', 8000),
                    messages: self::withoutThinking($messages),
                    model: $this->provider->model,
                    system: self::withoutKeys($system, 'cache_control'),
                    tools: self::withoutKeys($tools, 'strict'),
                    requestOptions: $options,
                );
            } elseif ($this->provider->isOpenRouter()) {
                $message = $client->beta->messages->create(
                    maxTokens: (int) config('assistant.max_tokens', 8000),
                    messages: $messages,
                    model: $this->provider->model,
                    cacheControl: ['type' => 'ephemeral'],
                    outputConfig: ['effort' => (string) config('assistant.effort', 'medium')],
                    system: $system,
                    thinking: ['type' => 'adaptive'],
                    tools: $tools,
                    requestOptions: $options,
                );
            } else {
                $message = $client->beta->messages->create(
                    maxTokens: (int) config('assistant.max_tokens', 8000),
                    messages: $messages,
                    model: $this->provider->model,
                    cacheControl: ['type' => 'ephemeral'],
                    fallbacks: 'default',
                    outputConfig: ['effort' => (string) config('assistant.effort', 'medium')],
                    system: $system,
                    thinking: ['type' => 'adaptive'],
                    tools: $tools,
                    betas: [self::FALLBACK_BETA],
                    requestOptions: $options,
                );
            }
        } catch (APIException $e) {
            throw $this->unavailable($e);
        } catch (AnthropicException $e) {
            // The client itself couldn't be set up: no usable credentials.
            Log::warning('assistant.claude.unconfigured', ['provider' => $this->provider->name, 'error' => $e->getMessage()]);

            throw new AssistantUnavailable($this->noKey(), 0, $e);
        }

        /** @var list<array<string, mixed>> $content the blocks in the API's own format */
        $content = json_decode((string) json_encode($message->content), true);

        return [
            'content' => $content,
            'stop_reason' => $message->stopReason,
            'model' => $message->model,
            'usage' => [
                'input_tokens' => $message->usage->inputTokens,
                'output_tokens' => $message->usage->outputTokens,
                'cache_read_input_tokens' => $message->usage->cacheReadInputTokens,
                'cache_creation_input_tokens' => $message->usage->cacheCreationInputTokens,
            ],
            'refusal' => $message->stopReason !== 'refusal' ? null
                : ($message->stopDetails instanceof BetaRefusalStopDetails ? ($message->stopDetails->category ?? 'unspecified') : 'unspecified'),
        ];
    }

    private function client(): Client
    {
        if (! $this->provider->isKnown()) {
            throw new AssistantUnavailable('The assistant is not set up: ASSISTANT_PROVIDER must be "anthropic" or "openrouter". An admin needs to fix it.');
        }

        $options = $this->transporter === null ? null : ['transporter' => $this->transporter];
        $key = $this->provider->apiKey;
        $baseUrl = $this->provider->baseUrl;

        if ($this->provider->isOpenRouter()) {
            if ($key === null) {
                throw new AssistantUnavailable($this->noKey());
            }

            return new Client(authToken: $key, baseUrl: $baseUrl, requestOptions: $options);
        }

        // No key here: the SDK finds ANTHROPIC_API_KEY, ANTHROPIC_AUTH_TOKEN or an `ant auth login` profile itself.
        return $key !== null
            ? new Client(apiKey: $key, baseUrl: $baseUrl, requestOptions: $options)
            : new Client(baseUrl: $baseUrl, requestOptions: $options);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks  system blocks or tool definitions
     * @return list<array<string, mixed>>
     */
    private static function withoutKeys(array $blocks, string $key): array
    {
        return array_map(static function (array $block) use ($key): array {
            unset($block[$key]);

            return $block;
        }, $blocks);
    }

    /**
     * Claude's thinking blocks, left out for another model: only Claude can read them, and a chat
     * Claude started may carry on with another model after the provider is switched.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private static function withoutThinking(array $messages): array
    {
        return array_map(static function (array $message): array {
            if (is_array($message['content'] ?? null)) {
                $message['content'] = array_values(array_filter(
                    $message['content'],
                    static fn (mixed $block): bool => ! is_array($block) || ! in_array($block['type'] ?? null, ['thinking', 'redacted_thinking'], true),
                ));
            }

            return $message;
        }, $messages);
    }

    private function noKey(): string
    {
        return "The assistant is not connected: no {$this->provider->account()} API key is set. An admin needs to set {$this->provider->keySetting()}.";
    }

    /** What the panel user is told, and what the log keeps. */
    private function unavailable(APIException $e): AssistantUnavailable
    {
        $status = $e instanceof APIStatusException ? $e->status : null;
        Log::warning('assistant.claude.failed', [
            'provider' => $this->provider->name,
            'class' => $e::class,
            'status' => $status,
            'error' => $e->getMessage(),
            // A connection error's own message hides the cause (DNS, TLS certificates…).
            'cause' => $e->getPrevious()?->getMessage(),
        ]);

        $account = $this->provider->account();
        $model = $this->provider->modelName();
        $message = match (true) {
            $e instanceof AuthenticationException => "The assistant is not connected: its {$account} API key is missing or wrong. An admin needs to set {$this->provider->keySetting()}.",
            $e instanceof PaymentRequiredException, $e instanceof PermissionDeniedException => "The assistant's {$account} account can't be used right now (credits, billing or permissions). An admin needs to check it.",
            $e instanceof RateLimitException => 'Too many questions at once. Try again in a minute.',
            $e instanceof InternalServerException => "{$model} is busy right now. Try again in a moment.",
            $e instanceof APITimeoutException => "{$model} took too long to answer. Try again, or ask a narrower question.",
            $e instanceof APIConnectionException => "The server couldn't reach {$account}. Try again in a moment.",
            $e instanceof BadRequestException => "The question could not be sent to {$model}. Start a new chat and try again.",
            default => 'The assistant could not answer right now. Try again in a moment.',
        };

        return new AssistantUnavailable($message, 0, $e);
    }
}
