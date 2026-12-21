<?php

namespace App\Jobs;

use App\Contracts\DesignAi;
use App\Enums\ConceptStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\Ai\AiException;
use App\Support\ThrottledProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Step 1 of concept generation: read the brief, propose creative directions and
 * describe the pack. DrawDesignConcepts then draws every direction at once.
 */
class PlanDesignConcepts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds before the worker kills the job; set from DESIGN_AI_TIMEOUT. */
    public int $timeout = 960;

    public function __construct(public Project $project, public ?User $requestedBy = null)
    {
        $this->timeout = (int) config('ownlabel.ai.timeout', 900) + 60;
    }

    public function handle(DesignAi $ai): void
    {
        $project = $this->project;
        $project->update(['ai_started_at' => now(), 'ai_progress' => 0]);

        $progress = ThrottledProgress::make(
            fn (int $percent) => Project::query()->whereKey($project->id)->toBase()->update(['ai_progress' => $percent]),
        );

        try {
            $plan = $ai->planConcepts($project, $progress);
        } catch (Throwable $e) {
            $this->failed($e);

            return;
        }

        $project->update(['ai_status' => 'rendering', 'ai_progress' => 100, 'ai_error' => null]);

        $concepts = [];

        foreach ($plan['concepts'] as $direction) {
            $concepts[] = $project->concepts()->create([
                'version' => 1,
                'title' => mb_strimwidth((string) ($direction['title'] ?? 'Concept'), 0, 120),
                'summary' => $direction['summary'] ?? null,
                'direction' => [
                    'pack' => $plan['pack'],
                    'palette' => $direction['palette'] ?? [],
                    'typography' => $direction['typography'] ?? null,
                    'layout' => $direction['layout'] ?? null,
                    'imagery' => $direction['imagery'] ?? null,
                    'pack_colour' => $direction['pack_colour'] ?? null,
                    'closure_colour' => $direction['closure_colour'] ?? null,
                ],
                'status' => ConceptStatus::Rendering,
                'progress' => 0,
                'ai_model' => $plan['model'],
                'created_by' => $this->requestedBy?->id,
            ]);
        }

        $project->log('ai_planned', 'proposed '.count($concepts).' design directions', null, ['model' => $plan['model']]);

        DrawDesignConcepts::dispatch($project, array_map(fn ($concept) => $concept->id, $concepts));
    }

    public function failed(Throwable $e): void
    {
        if (! $e instanceof AiException) {
            Log::error('Design concept planning failed', ['project' => $this->project->id, 'exception' => $e]);
        }

        $this->project->update([
            'ai_status' => 'failed',
            'ai_error' => $e instanceof AiException ? $e->getMessage() : 'Something went wrong generating concepts. Please try again.',
        ]);
    }
}
