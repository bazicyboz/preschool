<?php

namespace App\Modules\Communication\Console;

use App\Modules\Communication\Models\Announcement;
use App\Modules\Communication\Models\Notification;
use App\Modules\Communication\Services\AnnouncementPublisher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Every minute: sends scheduled announcements whose time has come. */
class PublishAnnouncements extends Command
{
    protected $signature = 'communication:publish-announcements';

    protected $description = 'Send scheduled announcements that are due';

    public function handle(AnnouncementPublisher $publisher): int
    {
        $context = TenantContext::current();
        $due = $context->withoutTenancy(fn () => Announcement::query()
            ->where('publish_at', '<=', now())->where('publish_at', '>=', now()->subDay())
            ->whereNotIn('id', Notification::query()->where('event', 'announcement')->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.announcement_id'))"))
            ->get());

        foreach ($due as $announcement) {
            $context->run($announcement->tenant_id, fn () => $publisher->publish($announcement));
        }
        $this->info("Published {$due->count()} announcement(s).");

        return self::SUCCESS;
    }
}
