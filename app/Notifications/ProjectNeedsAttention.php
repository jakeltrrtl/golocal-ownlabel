<?php

namespace App\Notifications;

use App\Models\ActionItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells someone a project is waiting on them (or reminds them it still is).
 */
class ProjectNeedsAttention extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ActionItem $item, public bool $reminder = false) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $project = $this->item->project;
        $subject = ($this->reminder ? 'Reminder: ' : '').$project->reference.' '.$project->name.' is waiting on you';

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Hi '.$notifiable->name.',')
            ->line($this->item->reason)
            ->when($project->currentStage, fn (MailMessage $mail) => $mail->line('Current stage: '.$project->currentStage->name))
            ->when($this->item->due_at, fn (MailMessage $mail) => $mail->line('Please respond by '.$this->item->due_at->format('j M Y').'.'))
            ->action('Open project', route('projects.show', $project));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $project = $this->item->project;

        return [
            'action_item_id' => $this->item->id,
            'project_id' => $project->id,
            'project_reference' => $project->reference,
            'project_name' => $project->name,
            'reason' => $this->item->reason,
            'reminder' => $this->reminder,
            'url' => route('projects.show', $project),
        ];
    }
}
