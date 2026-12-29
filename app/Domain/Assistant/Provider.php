<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

/**
 * Who serves Claude to the assistant (config/assistant.php, "provider"):
 *
 * - anthropic: Anthropic's own API, with a Claude Console key.
 * - openrouter: OpenRouter's Anthropic-compatible Messages endpoint, with an OpenRouter key.
 *
 * Both take the same requests and send back the same reply format, so a stored chat doesn't
 * depend on which one answered it.
 */
final readonly class Provider
{
    public const ANTHROPIC = 'anthropic';

    public const OPENROUTER = 'openrouter';

    private function __construct(
        public string $name,
        public ?string $apiKey,
        public string $model,
        public ?string $baseUrl,
    ) {}

    public static function current(): self
    {
        $name = (string) config('assistant.provider', self::ANTHROPIC);
        $settings = (array) config("assistant.providers.{$name}", []);

        $key = $settings['api_key'] ?? null;
        $baseUrl = $settings['base_url'] ?? null;

        return new self(
            name: $name,
            apiKey: is_string($key) && trim($key) !== '' ? trim($key) : null,
            model: (string) ($settings['model'] ?? ''),
            baseUrl: is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : null,
        );
    }

    public function isKnown(): bool
    {
        return in_array($this->name, [self::ANTHROPIC, self::OPENROUTER], true);
    }

    public function isOpenRouter(): bool
    {
        return $this->name === self::OPENROUTER;
    }

    /** Claude itself, whoever serves it. OpenRouter also serves other families (openai/…, google/…). */
    public function isClaude(): bool
    {
        return ! $this->isOpenRouter() || preg_match('#^~?anthropic/#', $this->model) === 1;
    }

    /** The model as panel users are told of it. */
    public function modelName(): string
    {
        return $this->isClaude() ? 'Claude' : $this->model;
    }

    /** Whose account the key belongs to, as panel users and admins are told. */
    public function account(): string
    {
        return $this->isOpenRouter() ? 'OpenRouter' : 'Anthropic';
    }

    /** The .env setting that holds the key. */
    public function keySetting(): string
    {
        return $this->isOpenRouter() ? 'OPENROUTER_API_KEY' : 'ANTHROPIC_API_KEY';
    }

    /** Where the totals go, for the page's fine print. */
    public function label(): string
    {
        if (! $this->isOpenRouter()) {
            return 'Claude (Anthropic)';
        }

        return $this->isClaude() ? 'Claude (Anthropic) via OpenRouter' : "{$this->model} via OpenRouter";
    }
}
