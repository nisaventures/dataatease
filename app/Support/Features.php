<?php

namespace App\Support;

use App\Models\SystemSetting;

/** Platform features Super Admin can switch on or off (System settings). */
final class Features
{
    /** Messages between clients and Data At Ease on an order. Off unless switched on. */
    public static function clientMessages(): bool
    {
        return (bool) SystemSetting::get('client_messages', false);
    }
}
