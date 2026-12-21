<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Enums\StageKind;
use App\Jobs\PlanDesignConcepts;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Moves projects through their journey (the board columns) and enforces who may do so.
 */
class ProjectWorkflow
{
    public function __construct(private ActionRouter $router) {}

    public function start(Project $project, ?User $actor): void
    {
        $first = $project->journey?->stages()->first();

        $project->forceFill([
            'current_stage_id' => $first?->id,
            'stage_entered_at' => now(),
        ])->save();

        $project->log('created', 'started the project', $actor);

        $this->entered($project, $actor);
    }

    /**
     * Directors can move any active project. Others can complete a stage they are
     * responsible for, as long as it doesn't need director approval.
     */
    public function canAdvance(User $user, Project $project): bool
    {
        $stage = $project->currentStage;

        if ($project->status !== ProjectStatus::Active || $stage === null || $stage->next() === null) {
            return false;
        }

        if ($user->isDirector()) {
            return true;
        }

        return ! $stage->requires_approval
            && $stage->responsible_role === $user->role
            && $project->hasMember($user);
    }

    public function canMoveTo(User $user, Project $project, JourneyStage $stage): bool
    {
        if ($stage->journey_id !== $project->journey_id || $stage->id === $project->current_stage_id) {
            return false;
        }

        if ($user->isDirector()) {
            return true;
        }

        return $stage->is($project->currentStage?->next()) && $this->canAdvance($user, $project);
    }

    /**
     * Reasons the current stage can't be signed off yet.
     *
     * @return list<string>
     */
    public function blockers(Project $project): array
    {
        $stage = $project->currentStage;

        if ($stage?->kind === StageKind::AiDesign && $project->approvedConcept() === null) {
            return ['Approve one of the design concepts before moving on.'];
        }

        return [];
    }

    public function advance(Project $project, User $actor, ?string $note = null): JourneyStage
    {
        $next = $project->currentStage?->next();

        if ($next === null || ! $this->canAdvance($actor, $project)) {
            throw ValidationException::withMessages(['stage' => 'You can’t move this project on from its current stage.']);
        }

        $this->moveTo($project, $next, $actor, $note);

        return $next;
    }

    public function moveTo(Project $project, JourneyStage $stage, User $actor, ?string $note = null): void
    {
        if (! $this->canMoveTo($actor, $project, $stage)) {
            throw ValidationException::withMessages(['stage' => 'You don’t have permission to move this project there.']);
        }

        $from = $project->currentStage;
        $forward = $from === null || $stage->position > $from->position;

        if ($forward && ($blockers = $this->blockers($project)) !== []) {
            throw ValidationException::withMessages(['stage' => $blockers[0]]);
        }

        $project->current_stage_id = $stage->id;
        $project->stage_entered_at = now();

        if ($stage->kind === StageKind::Complete) {
            $project->status = ProjectStatus::Completed;
        } elseif ($project->status === ProjectStatus::Completed) {
            $project->status = ProjectStatus::Active;
        }

        $project->save();
        $project->setRelation('currentStage', $stage);

        $project->log(
            'stage_changed',
            ($forward ? 'moved the project to ' : 'sent the project back to ').$stage->name,
            $actor,
            array_filter(['from' => $from?->name, 'to' => $stage->name, 'note' => $note]),
        );

        if ($note !== null && trim($note) !== '') {
            $project->comments()->create([
                'user_id' => $actor->id,
                'journey_stage_id' => $from?->id,
                'body' => $note,
            ]);
        }

        $this->entered($project, $actor);
    }

    public function changeStatus(Project $project, ProjectStatus $status, User $actor): void
    {
        if ($project->status === $status) {
            return;
        }

        $project->update(['status' => $status]);
        $project->log('status_changed', 'marked the project as '.strtolower($status->label()), $actor);

        if ($status === ProjectStatus::Active) {
            $this->router->stageEntered($project, $actor);
        } else {
            $this->router->resolveAll($project);
        }
    }

    private function entered(Project $project, ?User $actor): void
    {
        $this->router->stageEntered($project, $actor);

        if ($project->currentStage?->kind === StageKind::AiDesign
            && config('ownlabel.ai.auto_generate')
            && app(DesignStudio::class)->setupProblem() === null
            && $project->concepts()->doesntExist()
            && $project->ai_status !== 'planning') {
            $project->update(['ai_status' => 'planning', 'ai_error' => null, 'ai_progress' => 0, 'ai_started_at' => null]);
            PlanDesignConcepts::dispatch($project, $actor)->afterCommit();
        }
    }
}
