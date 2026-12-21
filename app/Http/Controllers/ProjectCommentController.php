<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ActionRouter;
use App\Services\ProjectCreator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Comments and file uploads (supplier artwork, samples, specs). Posting one
 * clears your own flag and flags whoever needs to reply next.
 */
class ProjectCommentController extends Controller
{
    public function store(Request $request, Project $project, ProjectCreator $creator, ActionRouter $router): RedirectResponse
    {
        Gate::authorize('comment', $project);

        $uploads = config('ownlabel.uploads');

        $data = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:'.$uploads['max_kb'], 'mimes:'.$uploads['artwork_mimes']],
        ], [], ['files.*' => 'file']);

        $user = $request->user();
        $files = $request->file('files', []);

        DB::transaction(function () use ($project, $user, $data, $files, $creator) {
            $comment = $project->comments()->create([
                'user_id' => $user->id,
                'journey_stage_id' => $project->current_stage_id,
                'body' => trim((string) ($data['body'] ?? '')),
            ]);

            foreach ($files as $file) {
                $creator->storeFile($project, $file, 'comment', $user, $comment);
            }

            $project->log(
                $files === [] ? 'commented' : 'uploaded',
                $files === [] ? 'commented' : 'shared '.count($files).' '.str('file')->plural(count($files)),
                $user,
                ['comment_id' => $comment->id],
            );

            $project->touch();
        });

        $project->load('currentStage');
        $router->contributed($project, $user, $files === [] ? 'commented' : 'shared files');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Posted. The right people have been notified.']);

        return back();
    }
}
