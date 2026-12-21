<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Lib\Streaming\MessageAccumulator;

/**
 * Thin wrapper around the Anthropic SDK for "give me JSON matching this schema" calls.
 *
 * Every call streams (artwork responses are long), uses adaptive thinking, and opts in
 * to server-side fallbacks so a false-positive safety refusal is retried on another model
 * instead of failing the job.
 */
class ClaudeClient
{
    public function __construct(
        private Client $client,
        private string $model,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $content  user message content blocks
     * @param  array<string, mixed>  $schema  JSON schema for the response
     * @return array{data: array<string, mixed>, model: string}
     */
    public function structured(string $system, array $content, array $schema, string $effort, int $maxTokens = 64000): array
    {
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
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );

            $accumulator = MessageAccumulator::forBetaMessages();

            foreach ($stream as $event) {
                $accumulator->accumulate($event);
            }
        } catch (APIStatusException $e) {
            throw new AiException(match ($e->getType()) {
                'rate_limit_error' => 'The AI service is busy (rate limited). Please try again in a minute.',
                'overloaded_error' => 'The AI service is overloaded right now. Please try again shortly.',
                'authentication_error', 'permission_error' => 'The AI service rejected our credentials. Check ANTHROPIC_API_KEY.',
                default => 'The AI service returned an error: '.$e->getMessage(),
            }, previous: $e);
        } catch (APIConnectionException $e) {
            throw new AiException('Could not reach the AI service: '.$e->getMessage(), previous: $e);
        }

        if (! $accumulator->isComplete()) {
            throw new AiException('The AI response ended early. Please try again.');
        }

        $message = $accumulator->message();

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
}
