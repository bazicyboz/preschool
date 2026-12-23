<?php

namespace App\Modules\Crm\Notifications;

use App\Modules\Crm\Models\FollowUp;
use App\Modules\Crm\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FollowUpDue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FollowUp $followUp, public Lead $lead) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('preschool.frontend_url'), '/').'/crm/leads/'.$this->lead->id;

        $message = (new MailMessage)
            ->subject("Follow-up due: {$this->lead->parentName()} ({$this->lead->lead_no})")
            ->line(ucfirst(strtolower($this->followUp->type))." due {$this->followUp->due_at->timezone('Asia/Dubai')->format('D j M, g:i A')} (UAE time).");

        if ($this->followUp->purpose) {
            $message->line($this->followUp->purpose);
        }

        return $message->action('Open lead', $url);
    }
}
