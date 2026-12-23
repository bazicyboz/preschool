<?php

namespace App\Modules\Communication\Services;

use App\Modules\Communication\Models\Notification as NotificationRow;
use App\Modules\Communication\Notifications\PlainMail;
use App\Modules\Iam\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Sends to people by channel and records every message in the
 * notifications table: in-app messages are the rows themselves, email goes
 * out through the mail queue. SMS and WhatsApp plug in here at go-live.
 */
class Notifier
{
    /**
     * @param  iterable<string>  $userIds
     * @param  array{en: array{0: string, 1: string}, ar?: array{0: string, 1: string}}  $content  [subject, body] per language
     */
    public function send(iterable $userIds, string $event, array $content, array $channels = ['IN_APP'], array $data = []): int
    {
        $users = User::query()->whereIn('id', collect($userIds)->unique()->values())->where('status', 'ACTIVE')->get();

        foreach ($users as $user) {
            [$subject, $body] = $content[$user->preferred_locale] ?? $content['en'];

            if (in_array('IN_APP', $channels, true)) {
                NotificationRow::query()->create([
                    'user_id' => $user->id, 'recipient' => $user->id, 'channel' => 'IN_APP', 'event' => $event,
                    'subject' => $subject, 'body' => $body, 'data' => $data, 'status' => 'SENT', 'sent_at' => now(),
                ]);
            }

            if (in_array('EMAIL', $channels, true) && $user->email) {
                Notification::route('mail', $user->email)->notify(new PlainMail($subject, $body));
                NotificationRow::query()->create([
                    'user_id' => $user->id, 'recipient' => $user->email, 'channel' => 'EMAIL', 'event' => $event,
                    'subject' => $subject, 'body' => $body, 'data' => $data, 'status' => 'QUEUED',
                ]);
            }
        }

        return $users->count();
    }

    /** @return Collection<int, NotificationRow> */
    public function inbox(User $user, bool $unreadOnly = false): Collection
    {
        return NotificationRow::query()->where('user_id', $user->id)->where('channel', 'IN_APP')
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->latest()->limit(100)->get();
    }
}
