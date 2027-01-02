<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\Order;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Client Portal search (round 27): the signed-in company's orders by applicant name, email, Order ID or
 * the client's own reference, plus quick actions (New Order, Reorder, Batch Order, ...) the user may use.
 * Typing in the dashboard box shows the top matches in a dropdown; Enter opens this page with all of them.
 */
class SearchController extends Controller
{
    public const DROPDOWN_LIMIT = 6;

    public function index(Request $request): View
    {
        $user = $request->user('client');
        $q = trim((string) $request->query('q'));
        $dropdown = $request->boolean('dropdown');
        $orders = collect();
        $actions = collect();

        if (mb_strlen($q) >= 2) {
            $actions = self::matchingActions($user, $q);
            $orders = Order::forCompany($user->company)->with(['applicant', 'searches.product'])
                ->where(fn ($w) => $w->where('reference', 'like', "%{$q}%")->orWhere('client_reference', 'like', "%{$q}%")
                    ->orWhereHas('applicant', function ($a) use ($q) {
                        // Every word must match the first name, last name or email ("samar desai" finds Samar Desai).
                        foreach (preg_split('/\s+/', $q) as $word) {
                            $a->where(fn ($x) => $x->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")->orWhere('email', 'like', "%{$word}%"));
                        }
                    }))
                ->latest('id')->limit($dropdown ? self::DROPDOWN_LIMIT : 50)->get();
        }

        return view($dropdown ? 'portal.search._results' : 'portal.search.index', [
            'q' => $q, 'orders' => $orders, 'actions' => $dropdown ? $actions->take(4) : $actions, 'dropdown' => $dropdown,
        ]);
    }

    /** @return Collection<int, array{title: string, hint: string, icon: string, url: string}> */
    public static function matchingActions(ClientUser $user, string $q): Collection
    {
        $all = [
            ['New Order', 'Invite an applicant and choose the searches.', 'plus', 'portal.orders.create', [], 'orders.create', 'place start screen applicant'],
            ['Reorder', 'Order again for an applicant screened before.', 'refresh', 'portal.orders.reorder', [], 'orders.create', 'again repeat previous earlier rescreen'],
            ['Batch Order', 'Place several orders from an Excel file.', 'upload', 'portal.orders.bulk', [], 'orders.create', 'bulk upload excel spreadsheet many multiple import'],
            ['All Orders', 'Every order, with filters and sorting.', 'folder', 'portal.orders.index', [], null, 'list orders reports'],
            ['Invited Orders', 'Waiting for the applicant to complete the form.', 'mail', 'portal.orders.index', ['status' => 'invited'], null, 'orders pending form'],
            ['Requested Orders', 'Submitted and waiting for Data At Ease to start.', 'inbox', 'portal.orders.index', ['status' => 'requested'], null, 'orders submitted'],
            ['Ongoing Orders', 'Data At Ease is working on these.', 'clock', 'portal.orders.index', ['status' => 'ongoing'], null, 'orders in progress working'],
            ['Completed Orders', 'Reports ready to download.', 'check-circle', 'portal.orders.index', ['status' => 'completed'], null, 'orders reports ready done finished download'],
            ['Export Orders', 'Download your orders as a CSV file.', 'download', 'portal.orders.export', [], null, 'csv spreadsheet excel download'],
            ['Packages', 'Your saved collections of searches.', 'layers', 'portal.packages.index', [], 'packages.manage', 'bundles package'],
            ['Invoices', 'Invoices, payments and your statement.', 'receipt', 'portal.invoices.index', [], 'invoices.view', 'billing bills pay payments statement balance'],
            ['Company Profile', 'Company details and your team.', 'building', 'portal.company.edit', [], 'company.edit', 'company profile address team users'],
            ['Notifications', 'Updates about your orders.', 'bell', 'portal.notifications.index', [], null, 'alerts messages updates'],
            ['My Notifications', 'Choose which emails you receive.', 'settings', 'portal.notifications.preferences', [], null, 'notification settings preferences email'],
            ['Customize View', 'Choose and arrange the dashboard widgets.', 'dashboard', 'portal.dashboard', ['customize' => 1], null, 'dashboard widgets layout customize'],
        ];
        $words = preg_split('/\s+/', mb_strtolower($q));

        return collect($all)
            ->filter(fn ($a) => $a[5] === null || $user->can($a[5]))
            // Signed in as the client from the Operations Console: the user's own notification settings stay closed.
            ->reject(fn ($a) => $a[3] === 'portal.notifications.preferences' && Impersonation::active())
            ->filter(function ($a) use ($words) {
                $text = mb_strtolower($a[0].' '.$a[6]);

                return collect($words)->every(fn ($w) => str_contains($text, $w));
            })
            ->map(fn ($a) => ['title' => $a[0], 'hint' => $a[1], 'icon' => $a[2], 'url' => route($a[3], $a[4])])
            ->values();
    }
}
