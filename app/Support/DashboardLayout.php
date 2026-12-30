<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Model;

/**
 * Each person's dashboard layout (round 25): which widgets show, in what order, how wide
 * (columns of a 12-column grid), how tall (pixels, or automatic) and whether collapsed.
 * Kept as a system setting per user ("dashboard_layout.ops.12"), so no table is needed and
 * the layout follows the person to any computer.
 */
final class DashboardLayout
{
    /**
     * Widgets per area: key => [title, default columns, shown by default, permission or null].
     * The order here is the default order.
     */
    public const WIDGETS = [
        'ops' => [
            'status' => ['Order Status', 12, true, null],
            'clients' => ['Orders by Client', 6, true, null],
            'trend' => ['Reports Ordered Over Time', 6, true, null],
            'my_searches' => ['My Open Searches', 6, true, null],
            'activity' => ['Recent Activity', 8, true, null],
            'workload' => ['Workload', 4, true, null],
            'completed' => ['Recently Completed', 6, false, null],
            'time_off' => ['Who Is Off', 6, false, null],
        ],
        'portal' => [
            'status' => ['Order Status', 12, true, null],
            'quick_actions' => ['Quick Actions', 12, true, 'orders.create'],
            'orders' => ['Orders Placed', 6, true, null],
            'searches' => ['Searches Ordered', 6, true, null],
            'recent' => ['Recent Orders', 8, true, null],
            'attention' => ['Needs Your Attention', 4, true, null],
            'activity' => ['Recent Activity', 8, true, null],
            'company' => ['Your Company', 4, true, null],
            'reports_ready' => ['Reports Ready', 6, false, null],
            'invoices' => ['Open Invoices', 6, false, 'invoices.view'],
        ],
    ];

    /** Always first, full width and shown; it cannot be moved, resized or hidden (round 25). */
    public const LOCKED = 'status';

    public const MIN_COLS = 3;

    public const MIN_HEIGHT = 140;

    public const MAX_HEIGHT = 1600;

    private static function key(string $area, Model $user): string
    {
        return "dashboard_layout.{$area}.{$user->getKey()}";
    }

    /** Widgets this person may see, in their order, with their settings. */
    public static function for(string $area, Model $user): array
    {
        $saved = collect(SystemSetting::get(self::key($area, $user), []) ?: [])->keyBy('key');
        $allowed = collect(self::WIDGETS[$area])->filter(fn ($w) => $w[3] === null || $user->can($w[3]));

        $widgets = [];
        foreach ($allowed as $key => [$title, $cols, $shown]) {
            $s = $saved->get($key, []);
            $widgets[$key] = [
                'key' => $key,
                'title' => $title,
                'cols' => self::cols($s['cols'] ?? $cols),
                'height' => isset($s['height']) ? self::height($s['height']) : null,
                'collapsed' => (bool) ($s['collapsed'] ?? false),
                'hidden' => array_key_exists('hidden', $s) ? (bool) $s['hidden'] : ! $shown,
                'order' => $saved->has($key) ? $saved->keys()->search($key) : 1000 + count($widgets),
            ];
        }

        if (isset($widgets[self::LOCKED])) {
            $widgets[self::LOCKED] = ['cols' => 12, 'height' => null, 'collapsed' => false, 'hidden' => false, 'order' => -1, 'locked' => true] + $widgets[self::LOCKED];
        }

        return collect($widgets)->map(fn ($w) => $w + ['locked' => false])->sortBy('order')->values()->all();
    }

    /** The standard layout (used by the read-only "View as client" preview). */
    public static function defaults(string $area): array
    {
        $order = 0;

        return collect(self::WIDGETS[$area])->map(fn ($w, $key) => [
            'key' => $key, 'title' => $w[0], 'cols' => $w[1], 'height' => null, 'collapsed' => false, 'hidden' => ! $w[2], 'order' => $order++, 'locked' => $key === self::LOCKED,
        ])->values()->all();
    }

    /**
     * Save a layout sent by the page (order of the list = order on screen). Unknown keys are
     * ignored; widgets missing from the list keep their saved settings.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public static function save(string $area, Model $user, array $items): void
    {
        $known = array_keys(self::WIDGETS[$area]);
        $current = collect(self::for($area, $user))->keyBy('key');
        $out = [];
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if (! in_array($key, $known, true) || isset($out[$key]) || $key === self::LOCKED) {
                continue;
            }
            $was = $current->get($key, []);
            $out[$key] = [
                'key' => $key,
                'cols' => self::cols($item['cols'] ?? ($was['cols'] ?? 12)),
                'height' => array_key_exists('height', $item) ? ($item['height'] === null || $item['height'] === '' ? null : self::height($item['height'])) : ($was['height'] ?? null),
                'collapsed' => array_key_exists('collapsed', $item) ? (bool) $item['collapsed'] : (bool) ($was['collapsed'] ?? false),
                'hidden' => array_key_exists('hidden', $item) ? (bool) $item['hidden'] : (bool) ($was['hidden'] ?? false),
            ];
        }
        foreach ($current as $key => $w) {
            $out[$key] ??= ['key' => $key, 'cols' => $w['cols'], 'height' => $w['height'], 'collapsed' => $w['collapsed'], 'hidden' => $w['hidden']];
        }
        SystemSetting::put(self::key($area, $user), array_values($out));
    }

    public static function reset(string $area, Model $user): void
    {
        SystemSetting::where('key', self::key($area, $user))->delete();
        SystemSetting::flushCache();
    }

    private static function cols(mixed $cols): int
    {
        return max(self::MIN_COLS, min(12, (int) $cols));
    }

    private static function height(mixed $height): int
    {
        return max(self::MIN_HEIGHT, min(self::MAX_HEIGHT, (int) $height));
    }
}
