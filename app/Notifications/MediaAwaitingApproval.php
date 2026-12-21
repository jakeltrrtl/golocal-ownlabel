<?php

namespace App\Notifications;

use App\Models\MediaAsset;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MediaAwaitingApproval extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public MediaAsset $asset) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $uploader = $this->asset->uploader;

        return [
            'reason' => sprintf('%s uploaded "%s" to the media library - approve it so it can be used on briefs.', $uploader?->name ?? 'Someone', $this->asset->name),
            'url' => route('media.index', ['status' => 'pending']),
        ];
    }
}
