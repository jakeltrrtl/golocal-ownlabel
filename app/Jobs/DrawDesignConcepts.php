<?php

namespace App\Jobs;

use App\Enums\ConceptStatus;
use App\Models\DesignConcept;
use App\Models\Project;
use App\Services\ConceptRenderer;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Step 2 of concept generation: draw every planned concept at the same time, each
 * in its own process, so a set takes about as long as one concept even with a
 * single queue worker. Set CONCURRENCY_DRIVER=sync to draw them one by one.
 */
class DrawDesignConcepts implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds before the worker kills the job; set from DESIGN_AI_TIMEOUT. */
    public int $timeout = 960;

    /**
     * @param  list<int>  $conceptIds
     */
    public function __construct(public Project $project, public array $conceptIds)
    {
        $this->timeout = (int) config('ownlabel.ai.timeout', 900) + 60;
    }

    public function handle(): void
    {
        // Each task is rebuilt from its source code in a child process, so it must
        // be a closure of its own: one nested inside another can't be serialised.
        $tasks = [];

        foreach ($this->conceptIds as $id) {
            $tasks[] = static function () use ($id): void {
                app(ConceptRenderer::class)->render($id);
            };
        }

        try {
            Concurrency::run($tasks, (int) config('ownlabel.ai.timeout', 900));
        } catch (Throwable $e) {
            // Each drawing records its own result, so only a crashed or stopped
            // process gets here: mark whatever it left unfinished.
            Log::error('Drawing design concepts in parallel failed', ['project' => $this->project->id, 'exception' => $e]);

            $this->failUnfinished($e instanceof ProcessTimedOutException
                ? 'Drawing took too long and was stopped. Please try again.'
                : 'Something went wrong drawing this concept. Please try again.');
        }

        $this->finish();
    }

    public function failed(Throwable $e): void
    {
        Log::error('Drawing design concepts failed', ['project' => $this->project->id, 'exception' => $e]);

        $this->failUnfinished('Something went wrong drawing this concept. Please try again.');
        $this->finish();
    }

    private function failUnfinished(string $error): void
    {
        DesignConcept::query()
            ->whereIn('id', $this->conceptIds)
            ->where('status', ConceptStatus::Rendering)
            ->update(['status' => ConceptStatus::Failed, 'error' => $error]);
    }

    private function finish(): void
    {
        $project = $this->project->fresh() ?? $this->project;
        $concepts = DesignConcept::query()->whereIn('id', $this->conceptIds)->get();
        $ready = $concepts->where('status', ConceptStatus::Ready)->count();
        $total = $concepts->count();

        $allFailed = $total > 0 && $ready === 0;
        $firstError = $concepts->firstWhere('status', ConceptStatus::Failed)?->error;

        // Only one finisher flips the project out of "rendering" and logs the result.
        $flipped = Project::query()
            ->whereKey($project->id)
            ->where('ai_status', 'rendering')
            ->update($allFailed
                ? ['ai_status' => 'failed', 'ai_error' => $firstError ?? 'None of the concepts could be drawn. Please try again.']
                : ['ai_status' => 'idle']);

        if ($flipped === 0 || $allFailed) {
            return;
        }

        $took = $project->ai_started_at !== null
            ? ' in '.CarbonInterval::seconds((int) round(abs(now()->diffInSeconds($project->ai_started_at))))->cascade()->forHumans(['parts' => 2])
            : '';

        $project->log('ai_concepts_ready', ($ready === $total
            ? "finished {$total} design concepts"
            : "finished {$ready} of {$total} design concepts").$took);
    }
}
