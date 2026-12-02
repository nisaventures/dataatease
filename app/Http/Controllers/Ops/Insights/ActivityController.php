<?php

namespace App\Http\Controllers\Ops\Insights;

use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\Product;
use App\Models\SavedView;
use App\Models\StaffUser;
use App\Support\ActivityLabels;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Activity Explorer (OP-23, OP-23b): one page to search every addition, edit,
 * deletion, status change, view and download across the system, with old and
 * new values, reason and export. Staff only.
 */
class ActivityController extends Controller
{
    public const EXPORT_LIMIT = 50000;

    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = SavedView::defaultRedirect($request, $request->user('staff'), 'activity')) {
            return $redirect;
        }

        $logs = $this->filtered($request)->with(['order:id,uuid,reference', 'company:id,name', 'product:id,name'])
            ->latest('id')->paginate(50)->withQueryString();

        return view('ops.activity.index', [
            'logs' => $logs,
            'filters' => $request->only(['from', 'until', 'actor', 'client', 'case', 'applicant', 'product', 'action', 'record', 'q']),
            'staff' => StaffUser::withTrashed()->orderBy('name')->get(['id', 'name']),
            'clients' => Company::orderBy('name')->get(['id', 'name']),
            'products' => Product::withTrashed()->orderBy('name')->get(['id', 'name']),
            'events' => AuditLog::query()->distinct()->orderBy('event')->pluck('event'),
            'records' => AuditLog::query()->whereNotNull('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(['order:id,reference', 'company:id,name', 'product:id,name']);
        $count = min((clone $query)->count(), self::EXPORT_LIMIT);
        Audit::event('activity_exported', null, ['rows' => $count, 'filters' => array_filter($request->only(['from', 'until', 'actor', 'client', 'case', 'applicant', 'product', 'action', 'record', 'q']))]);

        return Csv::download('activity-'.now()->format('Y-m-d-His').'.csv',
            ['Date', 'Time', 'Who', 'User type', 'Action', 'Record', 'Record ID', 'Client', 'Case', 'Search type', 'Changes', 'Old values', 'New values', 'Reason', 'IP address'],
            function () use ($query) {
                $n = 0;
                foreach ($query->lazyByIdDesc(1000, 'id') as $log) {
                    if (++$n > self::EXPORT_LIMIT) {
                        break;
                    }
                    yield [
                        $log->created_at->appDate(), $log->created_at->format('H:i:s'), $log->actor_name ?? 'System', ucfirst($log->actor_type ?? 'system'),
                        ActivityLabels::event($log->event), ActivityLabels::record($log->auditable_type), $log->auditable_id,
                        $log->company?->name, $log->order?->reference, $log->product?->name, ActivityLabels::summary($log, 2000),
                        $log->old_values ? json_encode($log->old_values, JSON_UNESCAPED_UNICODE) : '', $log->new_values ? json_encode($log->new_values, JSON_UNESCAPED_UNICODE) : '',
                        $log->reason, $log->ip_address,
                    ];
                }
            });
    }

    /** @return Builder<AuditLog> */
    private function filtered(Request $request): Builder
    {
        $from = $this->date($request->query('from'));
        $until = $this->date($request->query('until'));
        $actor = (string) $request->query('actor', '');
        $action = (string) $request->query('action', '');
        $q = trim((string) $request->query('q', ''));

        return AuditLog::query()
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($until, fn ($query) => $query->where('created_at', '<=', $until->endOfDay()))
            ->when($actor !== '', function ($query) use ($actor) {
                if (preg_match('/^staff:(\d+)$/', $actor, $m)) {
                    return $query->where('actor_type', 'staff')->where('actor_id', (int) $m[1]);
                }

                return in_array($actor, ['staff', 'client', 'applicant'], true) ? $query->where('actor_type', $actor) : ($actor === 'system' ? $query->where(fn ($w) => $w->whereNull('actor_type')->orWhere('actor_type', 'system')) : $query);
            })
            ->when($request->integer('client'), fn ($query, $id) => $query->where('company_id', $id))
            ->when($request->integer('product'), fn ($query, $id) => $query->where('product_id', $id))
            ->when($request->filled('record'), fn ($query) => $query->where('auditable_type', (string) $request->query('record')))
            ->when($action !== '', function ($query) use ($action) {
                if (str_starts_with($action, 'group:')) {
                    $group = substr($action, 6);
                    if ($group === 'other') {
                        return $query->whereNotIn('event', collect(ActivityLabels::GROUPS)->flatMap(fn ($g) => $g[1])->all());
                    }

                    return $query->whereIn('event', ActivityLabels::eventsIn($group));
                }

                return $query->where('event', $action);
            })
            ->when(trim((string) $request->query('case', '')) !== '', function ($query) use ($request) {
                $ref = trim((string) $request->query('case'));
                $orders = Order::withTrashed()->where(fn ($o) => $o->where('reference', 'like', "%{$ref}%")->orWhere('client_reference', 'like', "%{$ref}%"))->limit(500)->get(['id', 'applicant_id']);

                // The case itself and its applicant record (created before the case had a number).
                return $query->where(fn ($w) => $w->whereIn('order_id', $orders->pluck('id'))->orWhereIn('applicant_id', $orders->pluck('applicant_id')->filter()));
            })
            ->when(trim((string) $request->query('applicant', '')) !== '', function ($query) use ($request) {
                $words = preg_split('/\s+/', trim((string) $request->query('applicant')));
                $ids = Applicant::withTrashed()->where(function ($a) use ($words) {
                    foreach ($words as $word) {
                        $a->where(fn ($w) => $w->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")->orWhere('email', 'like', "%{$word}%"));
                    }
                })->limit(500)->pluck('id');

                return $query->whereIn('applicant_id', $ids);
            })
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('reason', 'like', '%'.$q.'%')->orWhere('actor_name', 'like', '%'.$q.'%')->orWhere('ip_address', $q)));
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        $iso = DateFormat::toIso((string) $value);

        return is_string($iso) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso) ? CarbonImmutable::parse($iso, config('app.timezone')) : null;
    }

    /** Link to the record an entry is about, when staff can open it. */
    public static function link(AuditLog $log): ?string
    {
        return match (true) {
            $log->order !== null => route('ops.cases.show', $log->order->uuid),
            $log->auditable_type === 'company' => route('ops.clients.show', $log->auditable_id),
            $log->auditable_type === 'product' => route('ops.products.edit', $log->auditable_id),
            $log->auditable_type === 'staff_user' => route('ops.staff.edit', $log->auditable_id),
            $log->auditable_type === 'invoice' => route('ops.billing.invoice', $log->auditable_id),
            default => null,
        };
    }

    public static function who(AuditLog $log): string
    {
        return $log->actor_name ?? 'System';
    }

    public static function initials(AuditLog $log): string
    {
        return Str::upper(collect(explode(' ', self::who($log)))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode(''));
    }
}
