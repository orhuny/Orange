<?php

declare(strict_types=1);

/*
 * The admin panel's assistant (App\Domain\Assistant): a chat that answers questions about the
 * platform from read-only, totals-only lookups. Claude (Anthropic) writes the answers; only
 * totals ever leave the server, never a player or a single bet.
 */
return [

    // Off: the page is hidden from everyone.
    'enabled' => (bool) env('ASSISTANT_ENABLED', true),

    // Who serves Claude: "anthropic" (a Claude Console key) or "openrouter" (an OpenRouter key).
    // Switching is safe at any time: both speak the same Messages API, so old chats carry on.
    'provider' => env('ASSISTANT_PROVIDER', 'anthropic'),

    'providers' => [

        'anthropic' => [
            // Empty: the SDK looks for ANTHROPIC_API_KEY / ANTHROPIC_AUTH_TOKEN or an
            // `ant auth login` profile itself.
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ASSISTANT_MODEL', 'claude-opus-5-5'),
        ],

        'openrouter' => [
            'api_key' => env('OPENROUTER_API_KEY'),
            // OpenRouter's model names: anthropic/claude-opus-5.5, anthropic/claude-haiku-5.5…
            // Other families work too (openai/gpt-4o-mini…), without Claude's thinking and caching.
            'model' => env('OPENROUTER_MODEL', 'anthropic/claude-opus-5.5'),
            // Its Anthropic-compatible endpoint; the SDK adds /v1/messages.
            'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api'),
        ],

    ],

    // How hard Claude thinks before answering: low, medium, high, xhigh or max.
    'effort' => env('ASSISTANT_EFFORT', 'medium'),

    // Most tokens one reply may use, thinking included.
    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 8000),

    // Calls to Claude for one question (each lookup round is one). Bounds the cost of a question.
    'max_steps' => (int) env('ASSISTANT_MAX_STEPS', 8),

    // Questions each panel user may ask per UTC day; 0 = no limit.
    'daily_questions' => (int) env('ASSISTANT_DAILY_QUESTIONS', 100),

    // Longest a question may be, in characters.
    'max_question_length' => 2000,

    // Seconds to wait for one reply, and how many times the SDK retries a failed call. One call
    // runs inside one browser request, so keep timeout × (retries + 1) under the web server's limit.
    'timeout' => (float) env('ASSISTANT_TIMEOUT', 90),
    'max_retries' => (int) env('ASSISTANT_MAX_RETRIES', 1),

    // Rows one lookup may hand back.
    'max_rows' => 100,

    // Longest period one lookup may cover, in days.
    'max_days' => 400,

];
