<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SearchActivity;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\Application\FormSubmitter;
use App\Services\Notifier;
use App\Services\OrderPlacement;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\Features;
use App\Support\FilePreview;
use App\Support\OrderSort;
use App\Support\Text;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $company = $request->user('client')->company;
        $status = in_array($request->query('status'), Order::STATUSES, true) ? $request->query('status') : null;
        $search = trim((string) $request->query('q'));

        $sort = array_key_exists((string) $request->query('sort'), OrderSort::PORTAL) ? $request->query('sort') : 'newest';
        $orders = OrderSort::apply($this->filtered($request)->with(['applicant', 'searches.product']), $sort)
            ->paginate(25)->withQueryString();

        return view('portal.orders.index', [
            'orders' => $orders, 'status' => $status, 'search' => $search, 'sort' => $sort,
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
        $sort = array_key_exists((string) $request->query('sort'), OrderSort::PORTAL) ? $request->query('sort') : 'newest';
        $orders = OrderSort::apply($this->filtered($request)->with(['applicant', 'searches.product', 'createdBy']), $sort)->limit(5000)->get();
        Audit::event('orders_exported', $request->user('client')->company, ['count' => $orders->count()]);

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents correctly
            fputcsv($out, ['Order ID', 'Your reference', 'Applicant', 'Email', 'Status', 'Searches', 'Order date', 'Submitted', 'Completed', 'Ordered by']);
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

    /** Post a message to Data At Ease on this order (CP-10). */
    public function message(Request $request, string $order): RedirectResponse
    {
        abort_unless(Features::clientMessages(), 404);
        $order = $this->findOrder($request, $order);
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']])['body'];
        $user = $request->user('client');

        $order->messages()->create(['author_type' => $user->getMorphClass(), 'author_id' => $user->id, 'body' => $body, 'read_by_client_at' => now()]);
        app(Notifier::class)->messageToStaff($order);

        return redirect(route('portal.orders.show', $order).'#messages')->with('status', 'Message sent to Data At Ease.');
    }

    public function create(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.orders.create', [
            'bundles' => $company->bundles()->where('is_active', true)->with(['products' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get(),
            'products' => ProductCategory::group(Product::active()->ordered()->get()),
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
            'search_mode' => ['nullable', Rule::in(['package', 'a_la_carte'])],
            'bundle_id' => ['nullable', 'integer', Rule::exists('bundles', 'id')->where('company_id', $company->id)->where('is_active', true)->whereNull('deleted_at')],
            'products' => ['array'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
            'fill_mode' => ['required', Rule::in(['applicant', 'client'])],
            'client_reference' => ['nullable', 'string', 'max:100'],
            'instructions' => [$company->setting('order_notes_required') ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['instructions.required' => 'Please write a note for Data At Ease about this order.']);

        // Either a package (its searches) or à la carte (the ticked searches).
        $mode = $data['search_mode'] ?? (($data['bundle_id'] ?? null) ? 'package' : 'a_la_carte');
        if ($mode === 'package') {
            $bundle = ($data['bundle_id'] ?? null) ? $company->bundles()->find($data['bundle_id']) : null;
            if (! $bundle) {
                return back()->withInput()->withErrors(['bundle_id' => 'Choose a package, or switch to à la carte.']);
            }
            $productIds = $bundle->products()->where('status', 'active')->pluck('products.id')->all();
        } else {
            $bundle = null;
            $productIds = array_values(array_unique($data['products'] ?? []));
        }
        if (! $productIds) {
            return back()->withInput()->withErrors(['products' => $mode === 'package' ? 'This package has no searches that can be ordered.' : 'Select at least one search.']);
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
        $canAddSearches = $order->clientCanAddSearches() && $user->can('orders.edit-requested');
        $onOrder = $order->searches->pluck('product_id')->all();

        return view('portal.orders.show', [
            'order' => $order,
            'canEditSearches' => $canEditSearches,
            'canAddSearches' => $canAddSearches,
            'canEditInfo' => $order->status === 'requested' && $user->can('orders.edit-requested'),
            'missing' => app(OrderEditController::class)->missingInformation($order, $request),
            'releaseOnly' => self::awaitingSignedRelease($order, $user) !== null,
            'addable' => $canAddSearches ? ProductCategory::group(Product::active()->whereNotIn('id', $onOrder)->ordered()->get()) : collect(),
            'entriesBySection' => $order->entries()->get()->groupBy('section_key'),
            'timeline' => self::timeline($order),
        ]);
    }

    /**
     * What happened on the order and its reports, newest first, for the client:
     * status changes; searches added, removed, completed and (when the client's
     * reopen setting is on) reopened or corrected; invitation emails, reminders,
     * email changes and the first time the applicant opened the link; signing,
     * uploads, information changes and report downloads by the client's team.
     * Each line says who did it: a team member's name, "the applicant" or
     * "Data At Ease" (never a staff member's name, notes, due dates or turnaround, CP-16).
     *
     * @return Collection<int, array{at: CarbonInterface, title: string, detail: ?string}>
     */
    public static function timeline(Order $order): Collection
    {
        $events = collect();
        // Repeats of the same event (the same search completed again, the case moved to Ongoing again)
        // are counted: "Search completed x2". The key says what counts as the same event.
        $add = function ($at, string $title, ?string $detail = null, ?string $by = null, ?string $key = null) use ($events) {
            $detail = trim(implode(' · ', array_filter([$detail, $by ? 'by '.$by : null])));
            $events->push(['at' => $at, 'title' => $title, 'detail' => $detail !== '' ? $detail : null, 'key' => $key ?? $title]);
        };
        // Status changes.
        $statusTitles = ['invited' => 'Order placed', 'requested' => 'Submitted to Data At Ease', 'ongoing' => 'Ongoing', 'completed' => 'Completed', 'cancelled' => 'Canceled'];
        foreach ($order->statusHistory->sortBy('id') as $h) {
            $reopening = $h->from === 'completed';
            $add($h->created_at, $reopening ? 'Reopened' : ($statusTitles[$h->to] ?? ucfirst($h->to)),
                // A reopened search reopens the order too ("Reopened: reason"): the search line already gives the reason.
                match (true) {
                    $h->to === 'invited' => str_starts_with((string) $h->reason, 'Placed through ') ? substr($h->reason, 15) : null, // "New Order" or "Batch Order"
                    $reopening && str_starts_with((string) $h->reason, 'Reopened: ') => null,
                    default => $h->reason,
                }, $reopening ? 'Data At Ease' : null);
        }

        // Work on each search (always by Data At Ease).
        $names = OrderSearch::withTrashed()->where('order_id', $order->id)->with('product')->get()->mapWithKeys(fn ($s) => [$s->id => $s->product?->name]);
        // Reopens are always shown, with the reopen reason (the Reopen dialogs say so).
        // Edits to findings are internal work and never shown: the client sees the completed result.
        $searchTitles = ['completed' => 'Search completed', 'added' => 'Search added', 'removed' => 'Search removed', 'uploaded_pdf' => 'Search report file updated',
            'reopened' => 'Search reopened'];
        SearchActivity::whereIn('order_search_id', $names->keys())->whereIn('action', array_keys($searchTitles))->orderBy('id')->get()
            // Searches the client added or removed themselves are listed from the audit history below, with their name.
            ->reject(fn ($a) => in_array($a->action, ['added', 'removed'], true) && ! $a->staff_user_id)
            ->each(fn ($a) => $add($a->created_at, $searchTitles[$a->action],
                trim(implode(' · ', array_filter([$names[$a->order_search_id] ?? null, $a->action === 'reopened' ? rtrim(ucfirst((string) $a->note), '.') : null]))) ?: null, in_array($a->action, ['added', 'removed', 'reopened'], true) ? 'Data At Ease' : null,
                $searchTitles[$a->action].'|'.($names[$a->order_search_id] ?? $a->order_search_id)));

        // Everything else recorded against the order.
        $sections = collect(config('screening.sections'))->map(fn ($s) => $s['label']);
        $seenOpen = false;
        AuditLog::where('order_id', $order->id)->orderBy('id')->get()->each(function (AuditLog $log) use ($add, $sections, &$seenOpen) {
            $v = $log->new_values ?? [];
            [$actorType, $actorName] = $log->realActor();
            $by = match ($actorType) {
                'client' => $actorName,
                'applicant' => 'the applicant',
                'staff' => 'Data At Ease',
                default => null,
            };
            match ($log->event) {
                'searches_added' => $add($log->created_at, 'Search added', implode(', ', (array) ($v['searches'] ?? [])), $by, 'Search added|'.implode(', ', (array) ($v['searches'] ?? []))),
                'search_removed' => $add($log->created_at, 'Search removed', $v['search'] ?? null, $by, 'Search removed|'.($v['search'] ?? '')),
                'applicant_invited' => $add($log->created_at, 'Form link emailed to the applicant', $v['to'] ?? null, $actorType === 'client' ? $by : null),
                'applicant_email_changed' => $add($log->created_at, "Applicant's email changed", ($v['to'] ?? null), $by),
                'applicant_reminded' => $add($log->created_at, 'Reminder emailed to the applicant'),
                'invitation_opened' => $seenOpen ? null : ($seenOpen = true) && $add($log->created_at, 'Applicant opened the form link'),
                'consent_signed' => $add($log->created_at, 'Authorization signed', null, $by),
                'form_submitted' => null, // shown as "Submitted to Data At Ease"
                'document_uploaded' => $add($log->created_at, 'Document uploaded', Document::CATEGORIES[$v['category'] ?? ''] ?? null, $by),
                'applicant_information_changed' => $add($log->created_at, 'Applicant information updated', $sections[$v['section'] ?? ''] ?? null, $by),
                'report_uploaded' => $add($log->created_at, ($v['type'] ?? null) === 'full' ? 'Full report file updated' : 'Search report file updated', $v['search'] ?? null, 'Data At Ease'),
                'report_downloaded' => $actorType === 'client' ? $add($log->created_at, ['full' => 'Full report downloaded', 'progress' => 'Progress report downloaded'][$v['type'] ?? ''] ?? 'Search report downloaded', $v['search'] ?? null, $by) : null,
                'authorization_downloaded' => $actorType === 'client' ? $add($log->created_at, 'Signed authorization downloaded', null, $by) : null,
                'document_downloaded' => $actorType === 'client' ? $add($log->created_at, 'Document downloaded', null, $by) : null,
                'document_shared' => $add($log->created_at, 'Document shared by Data At Ease', null, null),
                'client_document_uploaded' => $add($log->created_at, 'Document uploaded', null, $by),
                'updated' => $log->auditable_type === 'order' && ($changed = array_intersect(array_keys($v), ['client_reference', 'instructions']))
                    ? $add($log->created_at, 'Order details updated', ucfirst(implode(', ', array_map(fn ($f) => $f === 'client_reference' ? 'your reference' : 'notes for Data At Ease', $changed))), $by) : null,
                default => null,
            };
        });

        // Same second: keep the natural order (placed, submitted, ongoing, searches, completed, downloads).
        $rank = ['Order placed' => 0, 'Submitted to Data At Ease' => 1, 'Ongoing' => 3, 'Search completed' => 5, 'Completed' => 6];

        $seen = [];

        return $events->values()->map(fn ($e, $i) => $e + ['_key' => sprintf('%012d-%d-%06d', $e['at']->getTimestamp(), $rank[$e['title']] ?? (str_ends_with($e['title'], 'downloaded') ? 7 : 4), $i)])
            ->sortBy('_key')->map(function ($e) use (&$seen) {
                $e['title'] .= Text::times($seen[$e['key']] = ($seen[$e['key']] ?? 0) + 1);

                return $e;
            })
            ->sortByDesc('_key')->map(fn ($e) => array_diff_key($e, ['_key' => 1, 'key' => 1]))->values();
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
    /** The client uploads files to the order for Data At Ease (round 25). */
    /**
     * The order's application is complete except the signed Disclosure and Authorization (for
     * example, it came from the Excel template). Returns the form, or null when that is not the case.
     */
    public static function awaitingSignedRelease(Order $order, $user): ?ApplicationForm
    {
        if (! $order->isAwaitingForm() || ! $user->can('orders.create')) {
            return null;
        }
        $form = new ApplicationForm(new ApplicationContext($order, 'client', $user, 'portal.orders.form.', ['order' => $order->uuid]));
        $left = $form->pages()->reject(fn ($p) => $p->type === 'review' || $form->isComplete($p));
        if ($left->isEmpty() || $left->contains(fn ($p) => $p->type !== 'release')) {
            return null;
        }

        return $form;
    }

    /** Upload the signed Disclosure and Authorization; the order then moves to Requested (round 25). */
    public function uploadSignedRelease(Request $request, string $order): RedirectResponse
    {
        $order = $this->findOrder($request, $order);
        $user = $request->user('client');
        $form = self::awaitingSignedRelease($order, $user);
        abort_unless($form, 404);
        $request->validate([
            'file' => ['required', 'file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
            'confirm' => ['accepted'],
        ], [
            'file.required' => 'Choose the signed Disclosure and Authorization.',
            'file.mimes' => 'Upload a PDF or a photo (JPG, PNG, HEIC, WEBP).',
            'file.max' => 'The file can be up to 10 MB.',
            'confirm.accepted' => 'Please confirm that the applicant personally signed this authorization.',
        ]);

        $doc = Document::store($order, $request->file('file'), 'signed_release', $user);
        Audit::event('release_uploaded', $order, ['document' => $doc->uuid, 'by' => 'client'], 'Signed authorization uploaded on the order page');
        foreach ($form->pages()->where('type', 'release') as $page) {
            $form->markComplete($page);
        }
        FormSubmitter::submit($form->context, 'Submitted on the applicant\'s behalf: signed authorization uploaded on the order page');

        return redirect()->route('portal.orders.show', $order)->with('status', 'Signed authorization uploaded. The order is now Requested, and Data At Ease will review it.');
    }

    public function uploadDocuments(Request $request, string $order): RedirectResponse
    {
        $order = $this->findOrder($request, $order);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
        ], ['files.required' => 'Choose at least one file.', 'files.*.mimes' => 'Upload photos (JPG, PNG, HEIC, WEBP) or PDFs.', 'files.*.max' => 'Each file can be up to 10 MB.']);

        foreach ($request->file('files') as $file) {
            $doc = Document::store($order, $file, 'client_upload', $request->user('client'));
            Audit::event('client_document_uploaded', $order, ['document' => $doc->uuid]);
        }
        $n = count($request->file('files'));
        app(Notifier::class)->clientDocumentsUploaded($order, $request->user('client'), $n);

        return redirect()->route('portal.orders.show', $order)->withFragment('documents')
            ->with('status', $n === 1 ? 'Your file was sent to Data At Ease.' : "Your {$n} files were sent to Data At Ease.");
    }

    public function document(Request $request, string $order, string $document): StreamedResponse
    {
        $order = $this->findOrder($request, $order);
        $doc = $order->documents()->where('uuid', $document)->visibleToClients()->firstOrFail();
        Audit::event('document_downloaded', $order, ['document' => $doc->uuid]);

        // ?inline=1: shown in the on-screen viewer (images and PDFs only); otherwise downloaded.
        return FilePreview::response($doc, $request->boolean('inline'));
    }
}
