<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\SavedView;
use App\Models\SearchActivity;
use App\Services\Notifier;
use App\Services\OrderPlacement;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\Features;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client orders. Every query is scoped to the signed-in user's company.
 * Clients never see turnaround times, ETAs, day counters or staff names.
 */
class OrderController extends Controller
{
    private function findOrder(Request $request, string $uuid): Order
    {
        return Order::forCompany($request->user('client')->company_id)->where('uuid', $uuid)->firstOrFail();
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = SavedView::defaultRedirect($request, $request->user('client'), 'portal-orders')) {
            return $redirect;
        }

        $company = $request->user('client')->company;
        $status = in_array($request->query('status'), Order::STATUSES, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('q'));

        $orders = $this->filtered($request)->with(['applicant', 'searches'])
            ->latest('id')->paginate(25)->withQueryString();

        return view('portal.orders.index', [
            'orders' => $orders, 'status' => $status, 'search' => $search,
            'filters' => $request->only(['from', 'to', 'product', 'requester']),
            'products' => Product::whereIn('id', OrderSearch::whereIn('order_id', Order::forCompany($company)->select('id'))->select('product_id'))->orderBy('name')->get(['id', 'name']),
            'requesters' => $company->users()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Orders of the signed-in company matching the list filters (CP-09). */
    private function filtered(Request $request)
    {
        $company = $request->user('client')->company;
        $status = in_array($request->query('status'), Order::STATUSES, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('q'));
        $from = DateFormat::toIso((string) $request->query('from'));
        $to = DateFormat::toIso((string) $request->query('to'));

        return Order::forCompany($company)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $from), fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $to), fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->when($request->integer('product'), fn ($q, $id) => $q->whereHas('searches', fn ($s) => $s->where('product_id', $id)))
            ->when($request->integer('requester'), fn ($q, $id) => $q->where('created_by_type', 'client_user')->where('created_by_id', $id))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")
                ->orWhere('client_reference', 'like', "%{$search}%")
                ->orWhereHas('applicant', fn ($a) => $a->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))));
    }

    /** CSV of the filtered orders. Never includes SSN, date of birth or any turnaround information. */
    public function export(Request $request): StreamedResponse
    {
        $orders = $this->filtered($request)->with(['applicant', 'searches.product', 'createdBy'])->latest('id')->limit(5000)->get();
        Audit::event('orders_exported', $request->user('client')->company, ['count' => $orders->count()]);

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents correctly
            fputcsv($out, ['Reference', 'Your reference', 'Applicant', 'Email', 'Status', 'Searches', 'Ordered', 'Submitted', 'Completed', 'Ordered by']);
            foreach ($orders as $order) {
                fputcsv($out, [
                    $order->reference, $order->client_reference, $order->applicant->fullName(), $order->applicant->email, ucfirst($order->status),
                    $order->searches->map(fn ($s) => $s->product->name)->implode('; '),
                    $order->created_at->appDate(), $order->submitted_at?->appDate(), $order->completed_at?->appDate(),
                    $order->createdBy?->name,
                ]);
            }
            fclose($out);
        }, 'orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Post a message to Data@Ease on this order (CP-10). */
    public function message(Request $request, string $order): RedirectResponse
    {
        abort_unless(Features::clientMessages(), 404);
        $order = $this->findOrder($request, $order);
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']])['body'];
        $user = $request->user('client');

        $order->messages()->create(['author_type' => $user->getMorphClass(), 'author_id' => $user->id, 'body' => $body, 'read_by_client_at' => now()]);
        app(Notifier::class)->messageToStaff($order);

        return redirect(route('portal.orders.show', $order).'#messages')->with('status', 'Message sent to Data@Ease.');
    }

    public function create(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.orders.create', [
            'bundles' => $company->bundles()->where('is_active', true)->with(['products' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get(),
            'products' => Product::active()->ordered()->get()->groupBy('category'),
        ]);
    }

    public function store(Request $request, OrderPlacement $placement): RedirectResponse
    {
        $user = $request->user('client');
        $company = $user->company;

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'search_mode' => ['nullable', Rule::in(['cluster', 'a_la_carte'])],
            'bundle_id' => ['nullable', 'integer', Rule::exists('bundles', 'id')->where('company_id', $company->id)->where('is_active', true)->whereNull('deleted_at')],
            'products' => ['array'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
            'fill_mode' => ['required', Rule::in(['applicant', 'client'])],
            'client_reference' => ['nullable', 'string', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        // Either a cluster (its searches) or à la carte (the ticked searches).
        $mode = $data['search_mode'] ?? (($data['bundle_id'] ?? null) ? 'cluster' : 'a_la_carte');
        if ($mode === 'cluster') {
            $bundle = ($data['bundle_id'] ?? null) ? $company->bundles()->find($data['bundle_id']) : null;
            if (! $bundle) {
                return back()->withInput()->withErrors(['bundle_id' => 'Choose a cluster, or switch to à la carte.']);
            }
            $productIds = $bundle->products()->where('status', 'active')->pluck('products.id')->all();
        } else {
            $bundle = null;
            $productIds = array_values(array_unique($data['products'] ?? []));
        }
        if (! $productIds) {
            return back()->withInput()->withErrors(['products' => $mode === 'cluster' ? 'This cluster has no searches that can be ordered.' : 'Tick at least one search.']);
        }

        try {
            $order = $placement->place($company, $user, $data, $productIds, $bundle, $data['fill_mode'], $data['client_reference'] ?? null, $data['instructions'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['products' => $e->getMessage()]);
        }

        if ($data['fill_mode'] === 'client') {
            return redirect()->route('portal.orders.form.form', ['order' => $order->uuid])
                ->with('status', "Order {$order->reference} created. Complete the form for the applicant; a signed authorization upload is required.");
        }

        $result = $placement->sendInvitation($order, $user);

        return redirect()->route('portal.orders.show', $order)->with($result['sent'] ? 'status' : 'warning', "Order {$order->reference} created. ".$result['message']);
    }

    public function show(Request $request, string $order): View
    {
        $order = $this->findOrder($request, $order)->load(['applicant', 'searches.product.resultFields', 'searches.results.entry', 'invitations', 'statusHistory', 'documents', 'createdBy', 'messages.author']);
        $order->messages()->whereNull('read_by_client_at')->where('author_type', 'staff_user')->update(['read_by_client_at' => now()]);

        $user = $request->user('client');
        $canEditSearches = $order->isEditableByClient() && $user->can('orders.edit-requested');
        $onOrder = $order->searches->pluck('product_id')->all();

        return view('portal.orders.show', [
            'order' => $order,
            'canEditSearches' => $canEditSearches,
            'canEditInfo' => $order->status === 'requested' && $user->can('orders.edit-requested'),
            'missing' => app(OrderEditController::class)->missingInformation($order, $request),
            'addable' => $canEditSearches ? Product::active()->whereNotIn('id', $onOrder)->ordered()->get()->groupBy('category') : collect(),
            'entriesBySection' => $order->entries()->get()->groupBy('section_key'),
            'timeline' => self::timeline($order),
        ]);
    }

    /**
     * What happened on the order, newest first, for the client: status changes,
     * searches added, removed, completed (and reopened, when the client's
     * setting allows), invitation emails and form progress. Never staff names,
     * notes, due dates or turnaround (CP-16).
     *
     * @return Collection<int, array{at: CarbonInterface, title: string, detail: ?string}>
     */
    public static function timeline(Order $order): Collection
    {
        $events = collect();
        $statusTitles = ['invited' => 'Order placed', 'requested' => 'Submitted to Data@Ease', 'ongoing' => 'Ongoing', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
        $showReopen = (bool) ($order->company->settings['notify_report_reopened'] ?? false);
        foreach ($order->statusHistory as $h) {
            // A completed order going back to Ongoing is a reopening: its reason is shown only when the client's reopen setting is on.
            $hideReason = $h->to === 'invited' || ($h->from === 'completed' && ! $showReopen);
            $events->push(['at' => $h->created_at, 'title' => $statusTitles[$h->to] ?? ucfirst($h->to), 'detail' => $hideReason ? null : $h->reason]);
        }

        $searchTitles = ['completed' => 'Search completed', 'added' => 'Search added', 'removed' => 'Search removed', 'reopened' => 'Search reopened'];
        $names = OrderSearch::withTrashed()->where('order_id', $order->id)->with('product')->get()->mapWithKeys(fn ($s) => [$s->id => $s->product?->name]);
        SearchActivity::whereIn('order_search_id', $names->keys())->whereIn('action', $showReopen ? array_keys($searchTitles) : ['completed', 'added', 'removed'])
            ->orderBy('id')->get()
            ->each(fn ($a) => $events->push(['at' => $a->created_at, 'title' => $searchTitles[$a->action], 'detail' => $names[$a->order_search_id] ?? null]));

        $auditTitles = ['searches_added' => 'Search added', 'search_removed' => 'Search removed', 'applicant_invited' => 'Form link emailed to the applicant',
            'applicant_reminded' => 'Reminder emailed to the applicant', 'invitation_opened' => 'Applicant opened the form link', 'applicant_information_changed' => 'Applicant information updated'];
        AuditLog::where('order_id', $order->id)->whereIn('event', array_keys($auditTitles))->orderBy('id')->get()
            ->each(function (AuditLog $log) use ($events, $auditTitles) {
                $detail = match ($log->event) {
                    'searches_added' => implode(', ', (array) ($log->new_values['searches'] ?? [])),
                    'search_removed' => $log->new_values['search'] ?? null,
                    'applicant_invited' => $log->new_values['to'] ?? null,
                    default => null,
                };
                $events->push(['at' => $log->created_at, 'title' => $auditTitles[$log->event], 'detail' => $detail ?: null]);
            });

        // Oldest first to keep only the first "opened the link", then newest first for display.
        $seenOpen = false;

        return $events->sortBy(fn ($e) => $e['at']->getTimestamp())->values()
            ->reject(function ($e) use (&$seenOpen) {
                $isOpen = $e['title'] === 'Applicant opened the form link';
                $skip = $isOpen && $seenOpen;
                $seenOpen = $seenOpen || $isOpen;

                return $skip;
            })->reverse()->values();
    }

    public function resendInvitation(Request $request, string $order, OrderPlacement $placement): RedirectResponse
    {
        $order = $this->findOrder($request, $order);
        if (! $order->isAwaitingForm()) {
            return back()->with('status', 'The form has already been submitted.');
        }

        $result = $placement->sendInvitation($order, $request->user('client'));

        return back()->with($result['sent'] ? 'status' : 'warning', $result['message'].' Earlier links no longer work.');
    }

    /** Files uploaded with the application, streamed only to users of the same company. */
    public function document(Request $request, string $order, string $document): StreamedResponse
    {
        $order = $this->findOrder($request, $order);
        $doc = $order->documents()->where('uuid', $document)->firstOrFail();
        Audit::event('document_downloaded', $order, ['document' => $doc->uuid]);

        return Storage::disk($doc->disk)->download($doc->path, $doc->original_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
