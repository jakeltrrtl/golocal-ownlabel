<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\JourneyStage;
use App\Models\Project;
use App\Services\ProjectWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Approving a stage, moving a card on the board and changing project status.
 */
class ProjectStageController extends Controller
{
    public function __construct(private ProjectWorkflow $workflow) {}

    public function advance(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('view', $project);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $stage = $this->workflow->advance($project, $request->user(), $data['note'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Approved. {$project->reference} is now at \"{$stage->name}\"."]);

        return back();
    }

    public function move(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('view', $project);

        $data = $request->validate([
            'stage_id' => ['required', 'integer', Rule::exists('journey_stages', 'id')->where('journey_id', $project->journey_id)],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        $stage = JourneyStage::findOrFail($data['stage_id']);
        $this->workflow->moveTo($project, $stage, $request->user(), $data['note'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$project->reference} moved to \"{$stage->name}\"."]);

        return back();
    }

    public function status(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manage', $project);

        $data = $request->validate(['status' => ['required', Rule::enum(ProjectStatus::class)]]);
        $status = ProjectStatus::from($data['status']);

        $this->workflow->changeStatus($project, $status, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Project marked as {$status->label()}."]);

        return back();
    }
}
