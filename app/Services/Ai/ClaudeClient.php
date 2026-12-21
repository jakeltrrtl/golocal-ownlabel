<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the Anthropic SDK for "give me JSON matching this schema" calls.
 *
 * Every call streams (artwork responses are long), uses adaptive thinking, and opts in
 * to server-side fallbacks so a false-positive safety refusal is retried on another model
 * instead of failing the job. Each call's duration and token use is logged.
 */
class ClaudeClient
{
    /** Seconds between progress reports while a response streams. */
    private const PROGRESS_EVERY = 0.4;

    public function __construct(
        private Client $client,
        private string $model,
        private string $speed = 'standard',
    ) {}

    /**
     * @param  list<array<string, mixed>>  $content  user message content blocks
     * @param  array<string, mixed>  $schema  JSON schema for the response
     * @param  (Closure(string, int): void)|null  $onProgress  called with the phase ("thinking" or "writing") and the characters of answer written so far
     * @param  string  $purpose  what the call is for, used in the timing log
     * @return array{data: array<string, mixed>, model: string}
     */
    public function structured(string $system, array $content, array $schema, string $effort, int $maxTokens = 64000, ?Closure $onProgress = null, string $purpose = 'request'): array
    {
        $speed = $this->speed === 'fast' ? 'fast' : 'standard';

        try {
            $message = $this->stream($system, $content, $schema, $effort, $maxTokens, $speed, $onProgress, $purpose);
        } catch (APIStatusException $e) {
            // Fast mode has its own, smaller rate limit: drop to standard speed rather than fail.
            if ($speed !== 'fast' || $e->getType() !== 'rate_limit_error') {
                throw $this->describe($e);
            }

            Log::warning('Design AI fast mode is rate limited; retrying at standard speed', ['purpose' => $purpose]);

            try {
                $message = $this->stream($system, $content, $schema, $effort, $maxTokens, 'standard', $onProgress, $purpose);
            } catch (APIStatusException $e) {
                throw $this->describe($e);
            }
        }

        if ($message->stopReason === 'refusal') {
            $category = $message->stopDetails?->category;

            throw new AiException('Claude declined this request'.($category ? " ({$category})" : '').'. Try rephrasing the brief or message.');
        }

        if ($message->stopReason === 'max_tokens') {
            throw new AiException('The design was too large to finish in one response. Try asking for a simpler change.');
        }

        // With a server-side fallback the stream keeps the declined attempt's partial
        // output, then a "fallback" block, then the substitute model's full answer:
        // only text after the last fallback block belongs to the final response.
        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'fallback') {
                $text = '';
            } elseif ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        $data = json_decode($text, true);

        if (! is_array($data)) {
            throw new AiException('The AI response could not be read. Please try again.');
        }

        return ['data' => $data, 'model' => $message->model];
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $schema
     * @param  (Closure(string, int): void)|null  $onProgress
     */
    private function stream(string $system, array $content, array $schema, string $effort, int $maxTokens, string $speed, ?Closure $onProgress, string $purpose): mixed
    {
        $startedAt = microtime(true);

        try {
            $stream = $this->client->beta->messages->createStream(
                maxTokens: $maxTokens,
                messages: [['role' => 'user', 'content' => $content]],
                model: $this->model,
                system: [['type' => 'text', 'text' => $system, 'cacheControl' => ['type' => 'ephemeral']]],
                thinking: ['type' => 'adaptive'],
                outputConfig: [
                    'effort' => $effort,
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                speed: $speed === 'fast' ? 'fast' : null,
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );

            $accumulator = MessageAccumulator::forBetaMessages();
            $written = 0;
            $firstTextAt = null;
            $reportedAt = 0.0;

            $report = function (string $phase, bool $force = false) use ($onProgress, &$written, &$reportedAt): void {
                $now = microtime(true);

                if ($onProgress !== null && ($force || $now - $reportedAt >= self::PROGRESS_EVERY)) {
                    $reportedAt = $now;
                    $onProgress($phase, $written);
                }
            };

            foreach ($stream as $event) {
                $accumulator->accumulate($event);

                if ($event->type === 'content_block_start') {
                    $block = $event->contentBlock->type;

                    if ($block === 'fallback') {
                        // The substitute model starts its answer again from the beginning.
                        $written = 0;
                    }

                    if ($block === 'thinking' || $block === 'redacted_thinking') {
                        $report('thinking', force: true);
                    }
                } elseif ($event->type === 'content_block_delta' && $event->delta->type === 'text_delta') {
                    $firstTextAt ??= microtime(true);
                    $written += strlen($event->delta->text);
                    $report('writing');
                }
            }
        } catch (APIConnectionException $e) {
            throw new AiException('Could not reach the AI service: '.$e->getMessage(), previous: $e);
        }

        if (! $accumulator->isComplete()) {
            throw new AiException('The AI response ended early. Please try again.');
        }

        $message = $accumulator->message();
        $seconds = microtime(true) - $startedAt;
        $outputTokens = $message->usage->outputTokens ?? 0;

        Log::info("Design AI {$purpose} took ".round($seconds, 1).'s', [
            'model' => $message->model,
            'speed' => $message->usage->speed ?? $speed,
            'effort' => $effort,
            'seconds' => round($seconds, 1),
            'seconds_to_first_text' => $firstTextAt !== null ? round($firstTextAt - $startedAt, 1) : null,
            'input_tokens' => $message->usage->inputTokens ?? null,
            'cache_read_tokens' => $message->usage->cacheReadInputTokens ?? null,
            'output_tokens' => $outputTokens,
            'output_tokens_per_second' => $seconds > 0 ? (int) round($outputTokens / $seconds) : null,
        ]);

        return $message;
    }

    private function describe(APIStatusException $e): AiException
    {
        return new AiException(match ($e->getType()) {
            'rate_limit_error' => 'The AI service is busy (rate limited). Please try again in a minute.',
            'overloaded_error' => 'The AI service is overloaded right now. Please try again shortly.',
            'authentication_error', 'permission_error' => 'The AI service rejected our credentials. Check ANTHROPIC_API_KEY.',
            default => 'The AI service returned an error: '.$e->getMessage(),
        }, previous: $e);
    }
}
