<?php

namespace App\Modules\Communication\Services;

use App\Modules\Communication\Models\Announcement;

class AnnouncementPublisher
{
    public function __construct(private Audience $audience, private Notifier $notifier) {}

    /** Sends to everyone in the audience and stamps publish_at; returns the number of people reached. */
    public function publish(Announcement $announcement): int
    {
        $userIds = $this->audience->resolve($announcement->audiences()->get(['audience_type', 'target_id'])->toArray(), $announcement->school_id);

        $count = $this->notifier->send($userIds, 'announcement', [
            'en' => [$announcement->title_en, $announcement->body_en],
            'ar' => [$announcement->title_ar ?: $announcement->title_en, $announcement->body_ar ?: $announcement->body_en],
        ], $announcement->channels ?? ['IN_APP'], ['announcement_id' => $announcement->id]);

        $announcement->forceFill(['publish_at' => $announcement->publish_at ?? now()])->save();

        return $count;
    }
}
