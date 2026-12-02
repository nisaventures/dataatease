<?php

namespace App\Http\Controllers;

use App\Support\AuthArea;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** In-app notification centre and "My notifications" preferences, for both areas. */
class NotificationController extends Controller
{
    private function user(Request $request)
    {
        return $request->user(AuthArea::make($request->route('area'))->guard);
    }

    /** Events this kind of user can receive. */
    public static function eventsFor(string $area): array
    {
        $audience = $area === 'ops' ? 'staff' : 'client';

        return collect(config('notifications.events'))->filter(fn ($e) => $e['audience'] === $audience)->all();
    }

    public function index(Request $request): View
    {
        $area = $request->route('area');

        return view('notifications.index', [
            'area' => $area,
            'notifications' => $this->user($request)->notifications()->latest()->paginate(25),
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = $this->user($request)->notifications()->findOrFail($notification);
        $item->markAsRead();
        $url = (string) ($item->data['url'] ?? '');

        // Only follow links into this application.
        return str_starts_with($url, url('/')) ? redirect()->to($url) : redirect()->route($request->route('area').'.notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $this->user($request)->unreadNotifications->markAsRead();

        return back()->with('status', 'All notifications marked as read.');
    }

    public function preferences(Request $request): View
    {
        $area = $request->route('area');
        $user = $this->user($request);

        return view('notifications.preferences', [
            'area' => $area,
            'user' => $user,
            'events' => self::eventsFor($area),
            'company' => $area === 'portal' ? $user->company : null,
        ]);
    }

    public function savePreferences(Request $request): RedirectResponse
    {
        $area = $request->route('area');
        $events = array_keys(self::eventsFor($area));
        $data = $request->validate([
            'prefs' => ['array'],
            'prefs.*.email' => ['nullable', 'boolean'],
            'prefs.*.in_app' => ['nullable', 'boolean'],
            'prefs.*.scope' => ['nullable', Rule::in(['mine', 'all'])],
        ]);

        $settings = [];
        foreach ($events as $event) {
            $row = $data['prefs'][$event] ?? [];
            $settings[$event] = [
                'email' => (bool) ($row['email'] ?? false),
                'in_app' => (bool) ($row['in_app'] ?? false),
                'scope' => ($row['scope'] ?? null) === 'all' ? 'all' : 'mine',
            ];
        }
        $this->user($request)->forceFill(['notification_settings' => $settings])->save();

        return to_route("{$area}.notifications.preferences")->with('status', 'Your notification choices are saved.');
    }
}
