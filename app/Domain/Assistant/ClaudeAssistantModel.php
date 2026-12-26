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

/**
 * Claude, through Anthropic's PHP SDK (Messages API).
 *
 * - Adaptive thinking at the configured effort.
 * - The server-side refusal fallback is on: if Claude declines a request, the API retries it
 *   on another model within the same call, instead of the question simply stopping.
 * - Caching: the system prompt's fixed part carries its own breakpoint (shared by every user),
 *   and the top-level one caches the conversation so far for the next step.
 */
final class ClaudeAssistantModel implements AssistantModel
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function reply(array $system, array $messages, array $tools): array
    {
        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: (int) config('assistant.max_tokens', 8000),
                messages: $messages,
                model: (string) config('assistant.model', 'claude-opus-5-5'),
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: 'default',
                outputConfig: ['effort' => (string) config('assistant.effort', 'medium')],
                system: $system,
                thinking: ['type' => 'adaptive'],
                tools: $tools,
                betas: [self::FALLBACK_BETA],
                requestOptions: [
                    'timeout' => (float) config('assistant.timeout', 90),
                    'maxRetries' => (int) config('assistant.max_retries', 1),
                ],
            );
        } catch (APIException $e) {
            throw self::unavailable($e);
        } catch (AnthropicException $e) {
            // The client itself couldn't be set up: no usable credentials.
            Log::warning('assistant.claude.unconfigured', ['error' => $e->getMessage()]);

            throw new AssistantUnavailable('The assistant is not connected to Claude: no Anthropic API key is set. An admin needs to set ANTHROPIC_API_KEY.', 0, $e);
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
        $key = config('assistant.api_key');

        // No key here: the SDK finds ANTHROPIC_API_KEY, ANTHROPIC_AUTH_TOKEN or an `ant auth login` profile itself.
        return is_string($key) && $key !== '' ? new Client(apiKey: $key) : new Client;
    }

    /** What the panel user is told, and what the log keeps. */
    private static function unavailable(APIException $e): AssistantUnavailable
    {
        $status = $e instanceof APIStatusException ? $e->getCode() : null;
        Log::warning('assistant.claude.failed', ['class' => $e::class, 'status' => $status, 'error' => $e->getMessage()]);

        $message = match (true) {
            $e instanceof AuthenticationException => 'The assistant is not connected to Claude: its Anthropic API key is missing or wrong. An admin needs to set ANTHROPIC_API_KEY.',
            $e instanceof PaymentRequiredException, $e instanceof PermissionDeniedException => "The assistant's Anthropic account can't be used right now (billing or permissions). An admin needs to check it.",
            $e instanceof RateLimitException => 'Too many questions at once. Try again in a minute.',
            $e instanceof InternalServerException => 'Claude is busy right now. Try again in a moment.',
            $e instanceof APITimeoutException => 'Claude took too long to answer. Try again, or ask a narrower question.',
            $e instanceof APIConnectionException => "The server couldn't reach Claude. Try again in a moment.",
            $e instanceof BadRequestException => 'The question could not be sent to Claude. Start a new chat and try again.',
            default => 'The assistant could not answer right now. Try again in a moment.',
        };

        return new AssistantUnavailable($message, 0, $e);
    }
}
