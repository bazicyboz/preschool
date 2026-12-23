<?php

namespace App\Modules\Communication\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PlainMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $subjectLine, public string $text) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->subjectLine);
        foreach (preg_split('/\R{2,}/', $this->text) as $paragraph) {
            $message->line($paragraph);
        }

        return $message;
    }
}
