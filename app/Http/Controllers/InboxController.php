<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What's waiting on me, plus my notification history.
 */
class InboxController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('inbox', [
            'actions' => $user->actionItems()
                ->open()
                ->with(['project.currentStage', 'raiser'])
                ->orderBy('due_at')
                ->get()
                ->map(fn (ActionItem $item) => [
                    'id' => $item->id,
                    'reason' => $item->reason,
                    'type' => $item->type,
                    'due_at' => $item->due_at?->toIso8601String(),
                    'overdue' => $item->isOverdue(),
                    'raised_by' => $item->raiser?->name,
                    'created_at' => $item->created_at?->toIso8601String(),
                    'project' => [
                        'id' => $item->project->id,
                        'reference' => $item->project->reference,
                        'name' => $item->project->name,
                        'stage' => $item->project->currentStage?->name,
                    ],
                ])
                ->values(),
            'notifications' => $user->notifications()
                ->latest()
                ->limit(50)
                ->get()
                ->map(fn (DatabaseNotification $notification) => [
                    'id' => $notification->id,
                    'reason' => $notification->data['reason'] ?? '',
                    'url' => $notification->data['url'] ?? null,
                    'project' => isset($notification->data['project_reference'])
                        ? $notification->data['project_reference'].' '.$notification->data['project_name']
                        : null,
                    'reminder' => (bool) ($notification->data['reminder'] ?? false),
                    'read' => $notification->read_at !== null,
                    'created_at' => $notification->created_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }

    public function markRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    /** "Done - nothing more needed from me." */
    public function resolve(Request $request, ActionItem $item): RedirectResponse
    {
        $user = $request->user();
        abort_unless($item->user_id === $user->id || $user->isDirector(), 403);

        $item->update(['resolved_at' => now()]);
        $item->project->log('flag_cleared', 'cleared the flag: '.$item->reason, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marked as done.']);

        return back();
    }
}
