<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Client dashboard (CP-01): counts, recent orders, what needs attention and recent activity. No ETAs (CP-16). */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('client')->load('company');

        return view('portal.dashboard', ['user' => $user] + self::data($user->company));
    }

    /** Shared with the read-only "View as client" preview. */
    public static function data(Company $company): array
    {
        return [
            'company' => $company,
            'teamSize' => $company->users()->where('is_active', true)->count(),
            'counts' => Order::forCompany($company)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'recent' => Order::forCompany($company)->with('applicant')->latest('id')->limit(6)->get(),
            'attention' => self::attention($company),
            'activity' => OrderStatusHistory::whereIn('order_id', Order::forCompany($company)->select('id'))->with('order.applicant')->latest('id')->limit(8)->get(),
        ];
    }

    /**
     * Orders needing the client's action: expired or unopened invitation links,
     * forms to fill on the applicant's behalf, unread messages from Data@Ease.
     *
     * @return Collection<int, array{order: Order, reason: string, tone: string}>
     */
    public static function attention(Company $company): Collection
    {
        $items = collect();
        $invited = Order::forCompany($company)->where('status', 'invited')->with(['applicant', 'invitations'])->latest('id')->limit(50)->get();
        foreach ($invited as $order) {
            $link = $order->invitations->first();
            if (! $link && $order->fill_mode === 'client') {
                $items->push(['order' => $order, 'reason' => 'Form to complete on the applicant\'s behalf', 'tone' => 'info']);
            } elseif ($link && $link->expires_at->isPast()) {
                $items->push(['order' => $order, 'reason' => 'Invitation link expired: resend it', 'tone' => 'danger']);
            } elseif ($link && ! $link->opened_at && $link->created_at->lt(now()->subDays(3))) {
                $items->push(['order' => $order, 'reason' => 'Applicant has not opened the link yet', 'tone' => 'warning']);
            }
        }

        $unread = Order::forCompany($company)
            ->whereHas('messages', fn ($m) => $m->where('author_type', 'staff_user')->whereNull('read_by_client_at'))
            ->with('applicant')->limit(20)->get();
        foreach ($unread as $order) {
            $items->push(['order' => $order, 'reason' => 'New message from Data@Ease', 'tone' => 'accent']);
        }

        return $items->take(10);
    }
}
