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
        // Effort controls how hard Claude thinks. Artwork benefits from "high".
        'effort' => env('DESIGN_AI_EFFORT', 'high'),
        'chat_effort' => env('DESIGN_AI_CHAT_EFFORT', 'medium'),
        'concept_count' => (int) env('DESIGN_AI_CONCEPTS', 3),
        // Start generating concepts automatically when a project enters an AI design stage.
        'auto_generate' => (bool) env('DESIGN_AI_AUTO_GENERATE', true),
        // Seconds to wait for one streamed response (artwork can take several minutes).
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
