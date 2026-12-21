<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Services\ActionRouter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Directors assign suppliers, MNGP and colleagues to a project. Assigned
 * people can then see it and are flagged when it is waiting on them.
 */
class ProjectMemberController extends Controller
{
    public function update(Request $request, Project $project, ActionRouter $router): RedirectResponse
    {
        Gate::authorize('manage', $project);

        $data = $request->validate([
            'members' => ['present', 'array'],
            'members.*' => ['integer', Rule::exists('users', 'id')],
        ]);

        $actor = $request->user();
        $wanted = collect($data['members'])->map(fn ($id) => (int) $id)->unique();
        $current = $project->members()->pluck('users.id');

        $added = $wanted->diff($current)->values();
        $removed = $current->diff($wanted)->values();

        $project->members()->detach($removed->all());
        $project->members()->attach($added->all(), ['added_by' => $actor->id]);

        $names = fn ($ids) => User::query()->whereKey($ids)->orderBy('name')->pluck('name')->implode(', ');

        if ($added->isNotEmpty()) {
            $project->log('members_added', 'assigned '.$names($added), $actor);
        }

        if ($removed->isNotEmpty()) {
            $project->log('members_removed', 'removed '.$names($removed), $actor);
        }

        if ($added->isNotEmpty() || $removed->isNotEmpty()) {
            $router->refresh($project->fresh(['currentStage', 'creator']), $actor);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Project team updated.']);

        return back();
    }
}
