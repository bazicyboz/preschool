<?php

namespace App\Modules\Auth\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invite or password-reset email, in the recipient's language. */
class AuthLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $kind, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $locale = $notifiable->preferred_locale ?? 'en';
        $minutes = (int) config('preschool.auth.link_ttl_minutes');

        return (new MailMessage)
            ->subject(__("auth_mail.$this->kind.subject", [], $locale))
            ->greeting(__('auth_mail.greeting', ['name' => $notifiable->first_name], $locale))
            ->line(__("auth_mail.$this->kind.body", [], $locale))
            ->action(__("auth_mail.$this->kind.action", [], $locale), $this->url)
            ->line(__('auth_mail.expires', ['minutes' => $minutes], $locale));
    }
}
