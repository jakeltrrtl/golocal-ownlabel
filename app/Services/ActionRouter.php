<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Enums\StageKind;
use App\Enums\UserRole;
use App\Models\ActionItem;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ProjectNeedsAttention;
use Illuminate\Support\Collection;

/**
 * Works out who a project is waiting on and flags them, so nothing stalls.
 *
 * - Entering a stage flags whoever is responsible for that stage.
 * - A supplier/MNGP comment or upload flags Go Local (the project's directors).
 * - A Go Local comment flags the external party responsible for the current stage.
 * - Contributing clears your own flag on that project.
 */
class ActionRouter
{
    /**
     * Users who should act for the given role on this project. Assigned users
     * come first; directors fall back to the creator, then to every director.
     *
     * @return Collection<int, User>
     */
    public function usersForRole(Project $project, UserRole $role): Collection
    {
        $assigned = $project->membersWithRole($role);

        if ($assigned->isNotEmpty() || $role !== UserRole::Director) {
            return $assigned;
        }

        if ($project->creator?->isDirector()) {
            return collect([$project->creator]);
        }

        return User::query()->where('role', UserRole::Director)->get();
    }

    public function stageEntered(Project $project, ?User $actor): void
    {
        $this->resolveAll($project);
        $this->flagStage($project, $actor);
    }

    /**
     * Re-check who the current stage is waiting on after people were assigned or
     * removed, without re-notifying anyone who is already flagged.
     */
    public function refresh(Project $project, ?User $actor): void
    {
        $memberIds = $project->members()->pluck('users.id');

        $project->actionItems()->open()
            ->whereNotIn('user_id', $memberIds)
            ->whereHas('user', fn ($query) => $query->where('role', '!=', UserRole::Director))
            ->update(['resolved_at' => now()]);

        $this->flagStage($project, $actor);
    }

    private function flagStage(Project $project, ?User $actor): void
    {
        $stage = $project->currentStage;

        if ($stage === null || $project->status !== ProjectStatus::Active || $stage->kind === StageKind::Complete) {
            return;
        }

        $responsible = $this->usersForRole($project, $stage->responsible_role);

        if ($responsible->isEmpty()) {
            $this->flag(
                $project,
                $this->usersForRole($project, UserRole::Director),
                sprintf('Assign a %s to this project so "%s" can start.', $stage->responsible_role->label(), $stage->name),
                $actor,
                'assign',
            );

            return;
        }

        $project->actionItems()->open()->where('type', 'assign')->update(['resolved_at' => now()]);

        $this->flag($project, $responsible, $this->stageReason($project, $stage), $actor, 'stage');
    }

    private function stageReason(Project $project, JourneyStage $stage): string
    {
        $next = $stage->next();

        return match (true) {
            $stage->kind === StageKind::AiDesign && $next !== null && $project->approvedConcept() !== null => sprintf('The design for "%s" is approved: move it on to "%s".', $project->name, $next->name),
            $stage->kind === StageKind::AiDesign => sprintf('Review the AI design concepts for "%s" and approve one.', $project->name),
            $stage->kind === StageKind::Production => sprintf('Production artwork is needed for "%s".', $project->name),
            default => sprintf('"%s" is waiting on you at the "%s" stage.', $project->name, $stage->name),
        };
    }

    /**
     * Someone commented or uploaded: clear their flag and pass the ball on.
     */
    public function contributed(Project $project, User $actor, string $what): void
    {
        $this->resolveFor($project, $actor);

        $stage = $project->currentStage;

        if ($project->status !== ProjectStatus::Active) {
            return;
        }

        if ($actor->isDirector()) {
            // Replying doesn't sign off a stage that directors own: keep it on
            // this director's list (silently, since they raised it themselves).
            if ($stage !== null && $stage->responsible_role === UserRole::Director && $stage->kind !== StageKind::Complete) {
                $this->flag($project, [$actor], $this->stageReason($project, $stage), $actor, 'stage');
            }

            if ($stage !== null && $stage->responsible_role !== UserRole::Director) {
                $this->flag(
                    $project,
                    $project->membersWithRole($stage->responsible_role),
                    sprintf('%s from Go Local %s on "%s" - your response is needed.', $actor->name, $what, $project->name),
                    $actor,
                );
            }

            return;
        }

        $who = $actor->name.($actor->company ? ' ('.$actor->company->name.')' : '');
        $needsApproval = $stage !== null
            && $stage->requires_approval
            && $stage->responsible_role === $actor->role;

        $this->flag(
            $project,
            $this->usersForRole($project, UserRole::Director),
            $needsApproval
                ? sprintf('%s %s on "%s" - review it and approve the "%s" stage.', $who, $what, $project->name, $stage->name)
                : sprintf('%s %s on "%s" - a reply is needed.', $who, $what, $project->name),
            $actor,
        );
    }

    /**
     * @param  iterable<User>  $users
     */
    public function flag(Project $project, iterable $users, string $reason, ?User $raisedBy, string $type = 'reply'): void
    {
        $dueAt = $project->stageDueAt();

        if ($dueAt === null || $dueAt->isPast()) {
            $dueAt = now()->addDays(config('ownlabel.reply_within_days', 2));
        }

        foreach (collect($users)->unique('id') as $user) {
            $self = $raisedBy !== null && $user->is($raisedBy);

            // Nobody needs a "reply needed" flag for their own comment, but a stage
            // you moved the project into is still waiting on you (just no email).
            if ($self && $type === 'reply') {
                continue;
            }

            $item = $project->actionItems()->open()->where('user_id', $user->id)->first();

            if ($item !== null && $item->reason === $reason) {
                continue;
            }

            if ($item !== null) {
                $item->update(['type' => $type, 'reason' => $reason, 'raised_by' => $raisedBy?->id, 'due_at' => $dueAt, 'journey_stage_id' => $project->current_stage_id]);
            } else {
                $item = $project->actionItems()->create([
                    'user_id' => $user->id,
                    'journey_stage_id' => $project->current_stage_id,
                    'raised_by' => $raisedBy?->id,
                    'type' => $type,
                    'reason' => $reason,
                    'due_at' => $dueAt,
                ]);
            }

            if (! $self) {
                $user->notify(new ProjectNeedsAttention($item->setRelation('project', $project)));
            }
        }
    }

    public function resolveFor(Project $project, User $user): void
    {
        $project->actionItems()->open()->where('user_id', $user->id)->update(['resolved_at' => now()]);
    }

    public function resolveAll(Project $project): void
    {
        $project->actionItems()->open()->update(['resolved_at' => now()]);
    }

    /**
     * Re-notify people whose flags are past due. Each flag is reminded at most once a day.
     */
    public function sendReminders(): int
    {
        $sent = 0;

        ActionItem::query()
            ->open()
            ->where('due_at', '<', now())
            ->where(fn ($query) => $query->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDay()))
            ->with(['project.currentStage', 'user'])
            ->each(function (ActionItem $item) use (&$sent) {
                if ($item->project->status !== ProjectStatus::Active) {
                    return;
                }

                $item->user->notify(new ProjectNeedsAttention($item, reminder: true));
                $item->update(['reminded_at' => now()]);
                $sent++;
            });

        return $sent;
    }
}
