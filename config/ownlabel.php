<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Design AI
    |--------------------------------------------------------------------------
    |
    | "claude" calls the Anthropic API (set ANTHROPIC_API_KEY). "fake" returns
    | simple placeholder artwork so the platform can be demoed and tested
    | without spending API credit.
    |
    */

    'ai' => [
        'driver' => env('DESIGN_AI_DRIVER', 'claude'),
        'model' => env('DESIGN_AI_MODEL', 'claude-opus-5-5'),
        // Effort controls how long Claude thinks before it answers: low, medium, high,
        // xhigh or max. Higher effort can give more considered work but takes longer.
        // Planning is where the creative thinking happens; drawing carries out a
        // direction that is already decided, so it runs lower to keep concepts quick.
        'effort' => [
            'plan' => env('DESIGN_AI_PLAN_EFFORT', 'medium'),
            'artwork' => env('DESIGN_AI_ARTWORK_EFFORT', 'low'),
            'chat' => env('DESIGN_AI_CHAT_EFFORT', 'medium'),
            'production' => env('DESIGN_AI_PRODUCTION_EFFORT', 'high'),
        ],
        // "fast" streams output up to about 2.5 times faster at twice the per-token
        // price. Off by default. If fast mode is rate limited, the request is retried
        // at standard speed.
        'speed' => env('DESIGN_AI_SPEED', 'standard'),
        'concept_count' => (int) env('DESIGN_AI_CONCEPTS', 3),
        // Fake driver only: seconds each step takes, so the progress bar can be demoed.
        'fake_delay' => (float) env('DESIGN_AI_FAKE_DELAY', 0),
        // Start generating concepts automatically when a project enters an AI design stage.
        'auto_generate' => (bool) env('DESIGN_AI_AUTO_GENERATE', true),
        // Seconds to wait for one AI response before giving up. Each queued job makes one
        // request (concepts draw in parallel), so DB_QUEUE_RETRY_AFTER must stay above
        // this plus 60.
        'timeout' => (int) env('DESIGN_AI_TIMEOUT', 900),
    ],

    /*
    |--------------------------------------------------------------------------
    | Response flags
    |--------------------------------------------------------------------------
    |
    | When a project is waiting on someone and the stage has no target days,
    | they are asked to respond within this many days before reminders start.
    |
    */

    'reply_within_days' => (int) env('OWNLABEL_REPLY_WITHIN_DAYS', 2),

    'uploads' => [
        'max_kb' => 20480,
        'brief_mimes' => 'jpg,jpeg,png,webp,gif,pdf',
        'artwork_mimes' => 'jpg,jpeg,png,webp,gif,pdf,svg,ai,eps,zip',
        'media_mimes' => 'svg,png,jpg,jpeg,webp',
    ],

];
