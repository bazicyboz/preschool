<?php

namespace App\Modules\Attendance\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a guardian their child was marked absent without a reason on file. */
class AbsenceAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $childName, public string $date, public string $language = 'en') {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->language === 'ar'
            ? (new MailMessage)->subject("غياب {$this->childName} اليوم")
                ->line("تم تسجيل {$this->childName} غائباً بتاريخ {$this->date}.")
                ->line('إذا كان الغياب متوقعاً، يُرجى إبلاغ المدرسة بالسبب.')
            : (new MailMessage)->subject("{$this->childName} is marked absent today")
                ->line("{$this->childName} was marked absent on {$this->date}.")
                ->line('If you expected this, please let the school know the reason.');
    }
}
