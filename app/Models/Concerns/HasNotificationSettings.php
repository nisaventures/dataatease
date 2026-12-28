<?php

namespace App\Models\Concerns;

/**
 * Per-user notification choices: for each event, email and/or in-app, and
 * (client users) whether to hear about all the company's orders or only
 * the orders they placed.
 */
trait HasNotificationSettings
{
    public function initializeHasNotificationSettings(): void
    {
        $this->mergeCasts(['notification_settings' => 'array']);
        $this->attributes['notification_settings'] ??= null;
    }

    public function notificationSetting(string $event, string $key, mixed $default = true): mixed
    {
        return data_get($this->notification_settings, "{$event}.{$key}", $default);
    }

    public function wantsNotification(string $event, string $channel): bool
    {
        return (bool) $this->notificationSetting($event, $channel, config("notifications.events.{$event}.defaults.{$channel}", true));
    }

    /** Client users: "mine" (orders I placed, the default) or "all" (every order of the company). */
    public function notificationScope(string $event): string
    {
        return $this->notificationSetting($event, 'scope', 'mine') === 'all' ? 'all' : 'mine';
    }
}
