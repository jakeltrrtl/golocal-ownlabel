<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\Journey;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Services\ProjectPresenter;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Trello-style board: one column per stage of a journey.
 */
class BoardController extends Controller
{
    public function __invoke(Request $request, ProjectPresenter $presenter, ProjectWorkflow $workflow): Response
    {
        $user = $request->user();
        $journeys = Journey::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']);
        $journey = $journeys->firstWhere('id', $request->integer('journey')) ?? $journeys->first();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'completed' => ['nullable', 'boolean'],
        ]);

        $stages = $journey?->stages()->get() ?? collect();

        $projects = $journey === null ? collect() : ProjectPresenter::eagerLoad(Project::query())
            ->visibleTo($user)
            ->where('journey_id', $journey->id)
            ->whereIn('status', ($filters['completed'] ?? false)
                ? [ProjectStatus::Active, ProjectStatus::OnHold, ProjectStatus::Completed]
                : [ProjectStatus::Active, ProjectStatus::OnHold])
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters) {
                $term = '%'.trim($filters['q']).'%';
                $query->where(fn (Builder $search) => $search
                    ->where('name', 'like', $term)
                    ->orWhere('reference', 'like', $term)
                    ->orWhereHas('members', fn (Builder $members) => $members->where('name', 'like', $term)));
            })
            ->when($filters['mine'] ?? false, fn (Builder $query) => $query->whereHas('openActionItems', fn (Builder $items) => $items->where('user_id', $user->id)))
            ->orderBy('stage_entered_at')
            ->get();

        return Inertia::render('projects/board', [
            'journeys' => $journeys,
            'journey' => $journey ? ['id' => $journey->id, 'name' => $journey->name] : null,
            'stages' => $stages->map->toSummary()->values(),
            'projects' => $projects->map(fn (Project $project) => [
                ...$presenter->row($project, $user),
                'move_to' => $project->status === ProjectStatus::Active
                    ? $stages->filter(fn (JourneyStage $stage) => $workflow->canMoveTo($user, $project, $stage))->pluck('id')->values()
                    : [],
            ])->values(),
            'filters' => array_filter($filters),
        ]);
    }
}
