<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\StageKind;
use App\Models\Journey;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Services\ProjectPresenter;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $journeys = Journey::inDefaultOrder()->get(['id', 'name', 'is_default']);
        $journey = $journeys->firstWhere('id', $request->integer('journey')) ?? $journeys->first();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'completed' => ['nullable', 'boolean'],
        ]);
        $showLaunched = (bool) ($filters['completed'] ?? false);

        $stages = $journey?->stages()->get() ?? collect();

        $onBoard = Project::query()
            ->visibleTo($user)
            ->where('journey_id', $journey?->id)
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters) {
                $term = '%'.trim($filters['q']).'%';
                $query->where(fn (Builder $search) => $search
                    ->where('name', 'like', $term)
                    ->orWhere('reference', 'like', $term)
                    ->orWhereHas('members', fn (Builder $members) => $members->where('name', 'like', $term)));
            })
            ->when($filters['mine'] ?? false, fn (Builder $query) => $query->whereHas('openActionItems', fn (Builder $items) => $items->where('user_id', $user->id)));

        $projects = $journey === null ? collect() : ProjectPresenter::eagerLoad(clone $onBoard)
            ->whereIn('status', $showLaunched
                ? [ProjectStatus::Active, ProjectStatus::OnHold, ProjectStatus::Completed]
                : [ProjectStatus::Active, ProjectStatus::OnHold])
            ->orderBy('stage_entered_at')
            ->orderBy('id')
            ->get();

        return Inertia::render('projects/board', [
            'journeys' => $journeys,
            'journey' => $journey ? ['id' => $journey->id, 'name' => $journey->name] : null,
            'stages' => $stages->map->toSummary()->values(),
            'projects' => $projects->map(fn (Project $project) => [
                ...$presenter->row($project, $user),
                'column_id' => $this->column($project, $stages),
                'move_to' => $project->status === ProjectStatus::Active
                    ? $stages->filter(fn (JourneyStage $stage) => $workflow->canMoveTo($user, $project, $stage))->pluck('id')->values()
                    : [],
            ])->values(),
            // So the "Launched" column can say what the toggle is hiding instead of looking empty.
            'launched_hidden' => $journey === null || $showLaunched ? 0 : (clone $onBoard)->where('status', ProjectStatus::Completed)->count(),
            'filters' => array_filter($filters),
        ]);
    }

    /**
     * The column a project's card goes in. Launched (completed) projects belong in
     * the journey's "Complete" column, even if a director marked them completed
     * from an earlier stage. Everything else sits at its current stage, and a
     * project that has lost its stage starts again in the first column so it
     * never drops off the board.
     *
     * @param  Collection<int, JourneyStage>  $stages
     */
    private function column(Project $project, Collection $stages): ?int
    {
        $complete = $stages->last(fn (JourneyStage $stage) => $stage->kind === StageKind::Complete);

        if ($project->status === ProjectStatus::Completed && $complete !== null) {
            return $complete->id;
        }

        return $stages->contains('id', $project->current_stage_id)
            ? $project->current_stage_id
            : $stages->first()?->id;
    }
}
