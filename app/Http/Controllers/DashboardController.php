<?php

namespace App\Http\Controllers;

use App\Enums\MediaStatus;
use App\Enums\ProjectStatus;
use App\Models\ActionItem;
use App\Models\Journey;
use App\Models\JourneyStage;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\ProjectActivity;
use App\Services\ProjectPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ProjectPresenter $presenter): Response
    {
        $user = $request->user();
        $visible = fn () => Project::query()->visibleTo($user);

        $active = ProjectPresenter::eagerLoad($visible()->where('status', ProjectStatus::Active))->get();
        $overdue = $active->filter->isOverdue()->values();

        $journey = Journey::defaultJourney();
        $byStage = $journey === null ? [] : $journey->stages()->get()->map(fn (JourneyStage $stage) => [
            'id' => $stage->id,
            'name' => $stage->name,
            'color' => $stage->color,
            'count' => $active->where('current_stage_id', $stage->id)->count(),
        ])->values()->all();

        $visibleIds = $user->isDirector() ? null : $user->projects()->pluck('projects.id');

        return Inertia::render('dashboard', [
            'stats' => [
                'active' => $active->count(),
                'waiting_on_me' => $user->actionItems()->open()->count(),
                'overdue' => $overdue->count(),
                'launched_this_year' => $visible()->where('status', ProjectStatus::Completed)->whereYear('updated_at', now()->year)->count(),
                'media_pending' => $user->isDirector() ? MediaAsset::query()->where('status', MediaStatus::Pending)->count() : null,
            ],
            'actions' => $user->actionItems()
                ->open()
                ->with('project')
                ->orderBy('due_at')
                ->limit(8)
                ->get()
                ->map(fn (ActionItem $item) => [
                    'id' => $item->id,
                    'reason' => $item->reason,
                    'due_at' => $item->due_at?->toIso8601String(),
                    'overdue' => $item->isOverdue(),
                    'project' => ['id' => $item->project->id, 'reference' => $item->project->reference, 'name' => $item->project->name],
                ])
                ->values(),
            'overdue' => $overdue->take(6)->map(fn (Project $project) => $presenter->row($project, $user))->values(),
            'recent' => $active->sortByDesc('updated_at')->take(6)->map(fn (Project $project) => $presenter->row($project, $user))->values(),
            'byStage' => $byStage,
            'journey' => $journey ? ['id' => $journey->id, 'name' => $journey->name] : null,
            'activity' => ProjectActivity::query()
                ->with(['user', 'project'])
                ->when($visibleIds !== null, fn (Builder $q) => $q->whereIn('project_id', $visibleIds))
                ->latest('id')
                ->limit(12)
                ->get()
                ->map(fn (ProjectActivity $activity) => [
                    'id' => $activity->id,
                    'description' => $activity->description,
                    'user' => $activity->user?->name,
                    'project' => ['id' => $activity->project->id, 'reference' => $activity->project->reference, 'name' => $activity->project->name],
                    'created_at' => $activity->created_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }
}
