<?php

namespace App\Services;

use App\Enums\ConceptStatus;
use App\Jobs\GenerateProductionPack;
use App\Jobs\PlanDesignConcepts;
use App\Jobs\ReviseDesignConcept;
use App\Models\AiMessage;
use App\Models\DesignConcept;
use App\Models\ProductionDocument;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * User-facing actions in the AI design studio.
 */
class DesignStudio
{
    public function __construct(private ActionRouter $router) {}

    public function isBusy(Project $project): bool
    {
        return in_array($project->ai_status, ['planning', 'rendering'], true);
    }

    /**
     * Why the AI can't run at all, or null when it's set up.
     */
    public function setupProblem(): ?string
    {
        if (config('ownlabel.ai.driver') !== 'fake' && blank(config('services.anthropic.key'))) {
            return 'No Anthropic API key is set. Add ANTHROPIC_API_KEY to the .env file, then restart the queue worker.';
        }

        return null;
    }

    /**
     * True when AI work has been queued for a while but no queue worker has
     * picked it up, which usually means no worker is running. Only the
     * database queue can be inspected; other drivers report false.
     */
    public function queueStalled(int $afterSeconds = 20): bool
    {
        $connection = config('queue.default');

        if (config("queue.connections.{$connection}.driver") !== 'database') {
            return false;
        }

        return DB::connection(config("queue.connections.{$connection}.connection"))
            ->table(config("queue.connections.{$connection}.table", 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->subSeconds($afterSeconds)->getTimestamp())
            ->exists();
    }

    public function generate(Project $project, User $user): void
    {
        if (($problem = $this->setupProblem()) !== null) {
            throw ValidationException::withMessages(['ai' => $problem]);
        }

        if ($this->isBusy($project)) {
            throw ValidationException::withMessages(['ai' => 'The AI is already working on concepts for this project.']);
        }

        $project->update(['ai_status' => 'planning', 'ai_error' => null, 'ai_progress' => 0, 'ai_started_at' => null]);
        $project->log('ai_requested', 'asked the AI for new design concepts', $user);

        PlanDesignConcepts::dispatch($project, $user)->afterCommit();
    }

    public function chat(DesignConcept $concept, User $user, string $message): AiMessage
    {
        $project = $concept->project;

        if ($project->aiMessages()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['message' => 'Please wait for the AI to answer your last message.']);
        }

        $turn = $project->aiMessages()->create([
            'design_concept_id' => $concept->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $message,
            'status' => 'pending',
        ]);

        ReviseDesignConcept::dispatch($turn)->afterCommit();

        return $turn;
    }

    public function approve(DesignConcept $concept, User $user): void
    {
        if (! in_array($concept->status, [ConceptStatus::Ready, ConceptStatus::Approved], true)) {
            throw ValidationException::withMessages(['concept' => 'Only finished concepts can be approved.']);
        }

        $project = $concept->project;

        $project->concepts()
            ->where('status', ConceptStatus::Approved)
            ->whereKeyNot($concept->id)
            ->update(['status' => ConceptStatus::Ready, 'approved_by' => null, 'approved_at' => null]);

        $concept->update(['status' => ConceptStatus::Approved, 'approved_by' => $user->id, 'approved_at' => now()]);

        $project->log('concept_approved', "approved the design \"{$concept->title}\" (v{$concept->version})", $user, ['concept_id' => $concept->id]);

        // The stage now waits on someone moving the project on, not on a review.
        $this->router->refresh($project, $user);
    }

    public function productionPack(Project $project, User $user): ProductionDocument
    {
        $concept = $project->approvedConcept();

        if ($concept === null) {
            throw ValidationException::withMessages(['production' => 'Approve a design concept first.']);
        }

        if ($project->productionDocuments()->where('status', 'generating')->exists()) {
            throw ValidationException::withMessages(['production' => 'A production pack is already being drafted.']);
        }

        $document = $project->productionDocuments()->create([
            'design_concept_id' => $concept->id,
            'status' => 'generating',
            'created_by' => $user->id,
        ]);

        $project->log('production_pack_requested', 'asked the AI to draft a cutter guide and print spec', $user);

        GenerateProductionPack::dispatch($document)->afterCommit();

        return $document;
    }
}
