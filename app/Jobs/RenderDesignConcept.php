<?php

namespace App\Jobs;

use App\Contracts\DesignAi;
use App\Enums\ConceptStatus;
use App\Models\DesignConcept;
use App\Services\Ai\AiException;
use App\Support\SvgArtwork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Step 2 of concept generation: draw one direction as label artwork plus a product mockup.
 */
class RenderDesignConcept implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds before the worker kills the job; set from DESIGN_AI_TIMEOUT. */
    public int $timeout = 960;

    public function __construct(public DesignConcept $concept)
    {
        $this->timeout = (int) config('ownlabel.ai.timeout', 900) + 60;
    }

    public function handle(DesignAi $ai, SvgArtwork $svg): void
    {
        $concept = $this->concept;

        try {
            $result = $ai->renderConcept($concept);

            $concept->update([
                'label_svg' => $svg->sanitize($result['label_svg']),
                'mockup_svg' => $svg->sanitize($result['mockup_svg']),
                'direction' => [...($concept->direction ?? []), 'notes' => $result['notes']],
                'status' => ConceptStatus::Ready,
                'ai_model' => $result['model'],
                'error' => null,
            ]);
        } catch (Throwable $e) {
            $this->failed($e);

            return;
        }

        $this->finishProjectIfDone();
    }

    public function failed(Throwable $e): void
    {
        if (! $e instanceof AiException && ! $e instanceof InvalidArgumentException) {
            Log::error('Design concept rendering failed', ['concept' => $this->concept->id, 'exception' => $e]);
        }

        $this->concept->update([
            'status' => ConceptStatus::Failed,
            'error' => $e instanceof AiException || $e instanceof InvalidArgumentException
                ? $e->getMessage()
                : 'Something went wrong drawing this concept. Please try again.',
        ]);

        $this->finishProjectIfDone();
    }

    private function finishProjectIfDone(): void
    {
        $project = $this->concept->project;

        if ($project->concepts()->where('status', ConceptStatus::Rendering)->exists()) {
            return;
        }

        // Only the job that flips the project back to idle logs the result, so
        // parallel workers finishing together don't log it twice.
        $flipped = $project->newQuery()
            ->whereKey($project->id)
            ->where('ai_status', 'rendering')
            ->update(['ai_status' => 'idle']);

        if ($flipped === 0) {
            return;
        }

        $project->log('ai_concepts_ready', 'finished drawing the design concepts');
    }
}
