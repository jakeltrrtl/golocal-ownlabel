<?php

namespace App\Services;

use App\Enums\ConceptStatus;
use App\Models\ActionItem;
use App\Models\DesignConcept;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The compact project shape used by the list, the board and the dashboard.
 */
class ProjectPresenter
{
    /**
     * Relations a row needs. Concepts are loaded without their (large) SVG columns.
     *
     * @return array<int|string, mixed>
     */
    public static function with(): array
    {
        return [
            'currentStage',
            'creator',
            'members.company',
            'openActionItems.user',
            'concepts' => fn (HasMany $query) => $query
                ->select(['id', 'project_id', 'status', 'version', 'title', 'updated_at', 'approved_at'])
                ->whereIn('status', [ConceptStatus::Approved, ConceptStatus::Ready])
                ->orderByDesc('approved_at')
                ->orderByDesc('id'),
        ];
    }

    /**
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public static function eagerLoad(Builder $query): Builder
    {
        return $query->with(self::with());
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Project $project, User $viewer): array
    {
        $stage = $project->currentStage;
        $open = $project->openActionItems;
        $thumbnail = $project->concepts->firstWhere('status', ConceptStatus::Approved) ?? $project->concepts->first();

        return [
            'id' => $project->id,
            'reference' => $project->reference,
            'name' => $project->name,
            'status' => $project->status->value,
            'status_label' => $project->status->label(),
            'journey_id' => $project->journey_id,
            'stage' => $stage ? [
                'id' => $stage->id,
                'name' => $stage->name,
                'color' => $stage->color,
                'kind' => $stage->kind->value,
                'position' => $stage->position,
            ] : null,
            'stage_entered_at' => $project->stage_entered_at?->toIso8601String(),
            'stage_due_at' => $project->stageDueAt()?->toIso8601String(),
            'overdue' => $project->isOverdue(),
            'target_date' => $project->target_date?->toDateString(),
            'created_at' => $project->created_at?->toIso8601String(),
            'updated_at' => $project->updated_at?->toIso8601String(),
            'creator' => $project->creator?->name,
            'members' => $project->members->map->toSummary()->values()->all(),
            'waiting_on' => $open->map(fn (ActionItem $item) => $item->user?->name)->filter()->unique()->values()->all(),
            'waiting_on_me' => $open->contains('user_id', $viewer->id),
            'thumbnail' => $thumbnail ? self::labelUrl($thumbnail) : null,
            'ai_status' => $project->ai_status,
        ];
    }

    public static function labelUrl(DesignConcept $concept): string
    {
        return route('concepts.label', $concept).'?v='.$concept->updated_at?->timestamp;
    }

    public static function mockupUrl(DesignConcept $concept): string
    {
        return route('concepts.mockup', $concept).'?v='.$concept->updated_at?->timestamp;
    }
}
