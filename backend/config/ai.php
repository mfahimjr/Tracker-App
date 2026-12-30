<?php

// tracker-2-phase4-ai. AI runs in a labelled demo mode until AI_MODE=live and a key are set (requirement 1.3).
// Demo mode makes no network call. Live mode uses Claude through the official Anthropic PHP SDK.
return [
    'mode' => env('AI_MODE', 'demo'), // demo | live

    // Only "anthropic" is implemented. The choice and model names are configuration, not code.
    'provider' => env('AI_PROVIDER', 'anthropic'),
    'api_key' => env('AI_API_KEY'),
    'model' => env('AI_MODEL', 'claude-opus-5-5'),
    // Opus 5.5 always thinks; effort is the depth control (low | medium | high | xhigh | max).
    'effort' => env('AI_EFFORT', 'medium'),

    // Requirement 1.6: per-request output budget, prompt budget (characters sent, roughly 4 per token) and timeout.
    'max_tokens' => (int) env('AI_MAX_TOKENS', 4096),
    'max_prompt_chars' => (int) env('AI_MAX_PROMPT_CHARS', 60000),
    'timeout' => (int) env('AI_TIMEOUT', 60),

    // Requirement 1.8: per-user hourly limit (applied as route throttle) and company daily limit.
    'user_hourly_limit' => (int) env('AI_USER_HOURLY_LIMIT', 30),
    'daily_limit' => (int) env('AI_DAILY_LIMIT', 1000),

    // Requirement 2.2 and 2.6: extraction caps.
    'extractor' => [
        'max_chars' => 2_000_000,
        'max_seconds' => 30,
        'max_zip_entry_bytes' => 20 * 1024 * 1024,
    ],
    // Chunks of about 200 to 400 words with a 40 word overlap.
    'chunk' => ['min_words' => 200, 'max_words' => 400, 'overlap' => 40],

    // Requirement 3.3 and 4.3.
    'retrieval' => ['limit' => 8, 'candidates' => 400, 'min_score' => 0.15],

    // Requirement 5.5 and 6.5.
    'assistant' => ['context_messages' => 20, 'max_tool_calls' => 5, 'max_tool_chars' => 8000, 'retention_days' => 90],
    'proposal_minutes' => 30,

    // Requirement 8.4: pasted transcripts. Audio needs a transcription provider, which Claude does not offer.
    'meeting' => ['max_transcript_chars' => 100_000],
];
