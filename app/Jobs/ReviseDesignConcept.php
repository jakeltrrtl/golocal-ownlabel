<?php

namespace App\Jobs;

use App\Contracts\DesignAi;
use App\Enums\ConceptStatus;
use App\Models\AiMessage;
use App\Services\Ai\AiException;
use App\Support\PackShot;
use App\Support\SvgArtwork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Answers a design-studio chat message and, when asked for a change, saves a new version.
 */
class ReviseDesignConcept implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds before the worker kills the job; set from DESIGN_AI_TIMEOUT. */
    public int $timeout = 960;

    public function __construct(public AiMessage $message)
    {
        $this->timeout = (int) config('ownlabel.ai.timeout', 900) + 60;
    }

    public function handle(DesignAi $ai, SvgArtwork $svg, PackShot $packShots): void
    {
        $message = $this->message;
        $concept = $message->concept;
        $project = $message->project;

        if ($concept === null) {
            $this->failed(new AiException('The design this message was about no longer exists.'));

            return;
        }

        $history = $project->aiMessages()
            ->where('id', '<', $message->id)
            ->where('status', 'complete')
            ->latest('id')
            ->limit(12)
            ->get()
            ->reverse()
            ->map(fn (AiMessage $turn) => ['role' => $turn->role, 'content' => $turn->content])
            ->values()
            ->all();

        try {
            $result = $ai->reviseConcept($concept, $message->content, $history);

            $revision = null;

            if ($result['revised']) {
                $revision = $project->concepts()->create([
                    'parent_id' => $concept->id,
                    'version' => $concept->version + 1,
                    'title' => mb_strimwidth($result['title'] !== '' ? $result['title'] : $concept->title, 0, 120),
                    'summary' => $result['summary'] !== '' ? $result['summary'] : $concept->summary,
                    'direction' => $concept->direction,
                    'label_svg' => $svg->sanitize($result['label_svg']),
                    'mockup_svg' => $svg->sanitize($packShots->forConcept($concept)),
                    'status' => ConceptStatus::Ready,
                    'progress' => 100,
                    'ai_model' => $result['model'],
                    'created_by' => $message->user_id,
                ]);

                $project->log('ai_revised', "made version {$revision->version} of \"{$revision->title}\" for ".($message->user->name ?? 'a user'));
            }

            $project->aiMessages()->create([
                'design_concept_id' => $concept->id,
                'result_concept_id' => $revision?->id,
                'role' => 'assistant',
                'content' => $result['reply'] !== '' ? $result['reply'] : 'Done.',
                'status' => 'complete',
            ]);

            $message->update(['status' => 'complete']);
        } catch (Throwable $e) {
            $this->failed($e);
        }
    }

    public function failed(Throwable $e): void
    {
        if (! $e instanceof AiException && ! $e instanceof InvalidArgumentException) {
            Log::error('Design revision failed', ['message' => $this->message->id, 'exception' => $e]);
        }

        $this->message->update(['status' => 'failed']);

        $this->message->project->aiMessages()->create([
            'design_concept_id' => $this->message->design_concept_id,
            'role' => 'assistant',
            'content' => $e instanceof AiException || $e instanceof InvalidArgumentException
                ? 'Sorry, that didn’t work: '.$e->getMessage()
                : 'Sorry, something went wrong making that change. Please try again.',
            'status' => 'failed',
        ]);
    }
}
