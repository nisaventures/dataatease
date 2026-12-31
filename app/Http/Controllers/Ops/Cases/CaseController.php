<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Models\Applicant;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Document;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StaffUser;
use App\Services\CaseProcessing;
use App\Services\Notifier;
use App\Services\VerificationEmail;
use App\Support\Audit;
use App\Support\DateFormat;
use App\Support\Features;
use App\Support\FilePreview;
use App\Support\OrderSort;
use App\Support\RecordsFoundPeriod;
use App\Support\Ssn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Work queues (OP-02), bulk actions (OP-03/04) and the case workspace (OP-05). */
class CaseController extends Controller
{
    public const QUEUES = [
        'all' => 'All', 'invited' => 'Waiting on Applicant', 'mine' => 'My Work',
        'requested' => 'Requested', 'ongoing' => 'Ongoing', 'completed' => 'Completed',
    ];

    public static function find(string $uuid): Order
    {
        return Order::where('uuid', $uuid)->with(['company', 'applicant', 'searches.product.requirements', 'assignee'])->firstOrFail();
    }

    public function index(Request $request): View|RedirectResponse
    {
        $queue = array_key_exists($request->query('queue'), self::QUEUES) ? $request->query('queue') : 'requested';
        $me = $request->user('staff');
        $search = trim((string) $request->query('q'));
        $records = RecordsFoundPeriod::fromQueue($request);
        // More Filters (round 24): ordered between two dates, and a particular search.
        $orderedFrom = DateFormat::toIso((string) $request->query('ordered_from'));
        $orderedUntil = DateFormat::toIso((string) $request->query('ordered_until'));
        $sort = array_key_exists((string) $request->query('sort'), OrderSort::OPS) ? $request->query('sort') : 'queue';

        $query = Order::query()->with(['company', 'applicant', 'searches.product', 'searches.assignee', 'assignee'])
            ->when($request->integer('client'), fn ($q, $id) => $q->where('company_id', $id))
            // A person's work: cases assigned to them and cases with any search assigned to them (round 25).
            ->when($request->integer('assignee'), fn ($q, $id) => $q->where(fn ($w) => $w->where('assigned_to', $id)->orWhereHas('searches', fn ($s) => $s->where('assigned_to', $id))))
            ->when($records, fn ($q) => $q->whereHas('searches', fn ($s) => $records->searches($s)))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $orderedFrom), fn ($q) => $q->whereDate('created_at', '>=', $orderedFrom))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $orderedUntil), fn ($q) => $q->whereDate('created_at', '<=', $orderedUntil))
            ->when($request->integer('product'), fn ($q, $id) => $q->whereHas('searches', fn ($s) => $s->where('product_id', $id)))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")->orWhere('client_reference', 'like', "%{$search}%")
                ->orWhereHas('applicant', fn ($a) => $a->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))));

        $query = match ($queue) {
            'requested', 'ongoing', 'invited', 'completed' => $query->where('status', $queue),
            'mine' => $query->whereIn('status', ['requested', 'ongoing'])->where(fn ($q) => $q->where('assigned_to', $me->id)->orWhereHas('searches', fn ($s) => $s->where('assigned_to', $me->id))),
            default => $query,
        };

        if ($sort === 'queue') { // work queues: the longest-waiting case first; other lists: newest first
            in_array($queue, ['requested', 'ongoing', 'mine'], true) ? $query->orderBy('requested_at')->orderBy('id') : $query->orderByDesc('id');
        } else {
            OrderSort::apply($query, $sort);
        }

        $orders = $query->paginate(25)->withQueryString();

        return view('ops.cases.index', [
            'orders' => $orders, 'queue' => $queue, 'search' => $search, 'records' => $records, 'sort' => $sort,
            'filters' => array_filter($request->only(['ordered_from', 'ordered_until', 'product'])),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'counts' => $this->queueCounts($me),
            'clients' => Company::orderBy('name')->get(['id', 'name']),
            'staff' => StaffUser::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function queueCounts(StaffUser $me): array
    {
        return [
            'requested' => Order::where('status', 'requested')->count(),
            'ongoing' => Order::where('status', 'ongoing')->count(),
            'mine' => Order::whereIn('status', ['requested', 'ongoing'])->where(fn ($q) => $q->where('assigned_to', $me->id)->orWhereHas('searches', fn ($s) => $s->where('assigned_to', $me->id)))->count(),
            'invited' => Order::where('status', 'invited')->count(),
        ];
    }

    /** Move REQUESTED cases to ONGOING, individually or in bulk (OP-03), and/or assign them (OP-04). */
    public function bulk(Request $request, CaseProcessing $processing): RedirectResponse
    {
        $data = $request->validate([
            'orders' => ['required', 'array', 'min:1'],
            'orders.*' => ['uuid'],
            'action' => ['required', Rule::in(['ongoing', 'assign'])],
            'assignee' => ['nullable', 'integer', Rule::exists('staff_users', 'id')->where('is_active', true)],
        ], ['orders.required' => 'Select at least one case.']);
        $staff = $request->user('staff');
        $orders = Order::whereIn('uuid', $data['orders'])->get();

        if ($data['action'] === 'ongoing') {
            $moved = $orders->filter(fn ($o) => $processing->moveToOngoing($o, $staff))->count();

            return back()->with('status', "{$moved} ".str('case')->plural($moved).' moved to Ongoing.');
        }

        $assignee = $data['assignee'] ? StaffUser::find($data['assignee']) : null;
        $orders->each(fn ($o) => $processing->assign($o, $assignee, $staff));

        return back()->with('status', $orders->count().' '.str('case')->plural($orders->count()).' assigned to '.($assignee?->name ?? 'nobody').'.');
    }

    public function show(Request $request, string $order, CaseProcessing $processing, VerificationEmail $emails): View
    {
        $order = self::find($order);
        $order->load(['invitations', 'consents.version.document', 'documents.uploadedBy', 'statusHistory.actor', 'notes.staff', 'messages.author', 'reportUploads']);
        $order->messages()->whereNull('read_by_staff_at')->where('author_type', 'client_user')->update(['read_by_staff_at' => now()]);

        $tab = in_array($request->query('tab'), ['searches', 'applicant', 'documents', 'email', 'notes', 'history'], true) ? $request->query('tab') : 'searches';

        return view('ops.cases.show', ($tab === 'email' ? CandidateEmailController::tabData($request, $order, $emails) : []) + [
            'order' => $order,
            'tab' => $tab,
            'entriesBySection' => $order->entries()->get()->groupBy('section_key'),
            'duplicates' => $this->duplicates($order->applicant),
            'staff' => StaffUser::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'addable' => ProductCategory::group(Product::active()->whereNotIn('id', $order->searches->pluck('product_id'))->ordered()->get()),
            'history' => self::historyGroups($order),
        ]);
    }

    /** Same person screened recently (OP-09): same name and SSN last four within 180 days. */
    private function duplicates(Applicant $applicant)
    {
        if (! $applicant->national_id_last4) {
            return collect();
        }

        return Applicant::where('id', '!=', $applicant->id)->where('national_id_last4', $applicant->national_id_last4)
            ->whereRaw('LOWER(last_name) = ?', [mb_strtolower($applicant->last_name)])
            ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($applicant->first_name)])
            ->where('created_at', '>=', now()->subDays(180))->with(['order', 'company'])->limit(5)->get()
            ->filter(fn ($a) => $a->order);
    }

    public function moveToOngoing(Request $request, string $order, CaseProcessing $processing): RedirectResponse
    {
        $processing->moveToOngoing(self::find($order), $request->user('staff'));

        return back()->with('status', 'Case moved to Ongoing.');
    }

    public function assign(Request $request, string $order, CaseProcessing $processing): RedirectResponse
    {
        $id = $request->validate(['assignee' => ['nullable', 'integer', Rule::exists('staff_users', 'id')]])['assignee'] ?? null;
        $processing->assign(self::find($order), $id ? StaffUser::find($id) : null, $request->user('staff'));

        return back()->with('status', 'Assignment saved.');
    }

    public function reopen(Request $request, string $order, CaseProcessing $processing): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $processing->reopenCase(self::find($order), $request->user('staff'), $reason);

        return back()->with('status', 'Case reopened. Completed searches stay completed; you can now add, remove or reopen searches.');
    }

    public function complete(Request $request, string $order, CaseProcessing $processing): RedirectResponse
    {
        return $processing->completeCase(self::find($order), $request->user('staff'))
            ? back()->with('status', 'Report marked as complete.')
            : back()->with('warning', 'The report can be marked as complete once every search is completed.');
    }

    /**
     * The case's change history grouped by what changed: the case itself, the
     * applicant and their form, documents and reports, and each search by name.
     * Groups are ordered by their latest change; each lists its changes, newest first.
     *
     * @return Collection<int, array{title: string, icon: string, logs: Collection<int, AuditLog>}>
     */
    public static function historyGroups(Order $order, int $limit = 300): Collection
    {
        $logs = AuditLog::where(fn ($q) => $q->where('order_id', $order->id)
            ->orWhere(fn ($q) => $q->where('auditable_type', 'order')->where('auditable_id', $order->id))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'applicant')->where('auditable_id', $order->applicant_id)))
            ->latest('id')->limit($limit)->get();
        $products = Product::withTrashed()->whereIn('id', $logs->pluck('product_id')->filter()->unique())->pluck('name', 'id');

        return $logs->groupBy(function (AuditLog $log) {
            return match (true) {
                (bool) $log->product_id => 'search:'.$log->product_id,
                in_array($log->auditable_type, ['applicant', 'applicant_entry', 'applicant_consent', 'applicant_invitation'], true)
                    || in_array($log->event, ['candidate_email_sent', 'applicant_information_changed', 'applicant_invited', 'applicant_reminded', 'invitation_opened', 'applicant_email_changed', 'consent_signed', 'consent_accepted', 'form_submitted', 'form_page_completed', 'national_id_viewed'], true) => 'applicant',
                $log->auditable_type === 'document' || str_contains($log->event, 'download') || str_contains($log->event, 'upload') => 'documents',
                in_array($log->auditable_type, ['invoice', 'invoice_line'], true) => 'billing',
                default => 'case',
            };
        })->map(fn ($items, $key) => [
            'title' => str_starts_with($key, 'search:') ? 'Search: '.($products[(int) substr($key, 7)] ?? 'removed search') : ['applicant' => 'Applicant and form', 'documents' => 'Documents and reports', 'billing' => 'Billing', 'case' => 'Case'][$key],
            'icon' => str_starts_with($key, 'search:') ? 'search' : ['applicant' => 'users', 'documents' => 'download', 'billing' => 'receipt', 'case' => 'folder'][$key],
            'logs' => $items,
        ])->values();
    }

    public function addSearches(Request $request, string $order, CaseProcessing $processing): RedirectResponse
    {
        $data = $request->validateWithBag('addSearches', [
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'products.required' => 'Select at least one search to add.',
            'products.*.exists' => 'One of the chosen searches is no longer offered.',
            'reason.required' => 'Give a reason for adding (at least 5 characters).',
            'reason.min' => 'The reason must be at least 5 characters.',
        ]);
        $added = $processing->addSearches(self::find($order), $data['products'], $request->user('staff'), $data['reason']);

        return back()->with('status', $added ? 'Added: '.implode(', ', $added).'.' : 'Nothing new was added.');
    }

    public function removeSearch(Request $request, string $order, int $search, CaseProcessing $processing): RedirectResponse
    {
        $reason = $request->validateWithBag('removeSearch', ['reason' => ['required', 'string', 'min:5', 'max:500']], [
            'reason.required' => 'Give a reason for removing (at least 5 characters).',
            'reason.min' => 'The reason must be at least 5 characters.',
        ])['reason'];
        $item = self::find($order)->searches()->findOrFail($search ?: $request->integer('search_id'));
        try {
            $processing->removeSearch($item, $request->user('staff'), $reason);
        } catch (RuntimeException $e) {
            return back()->withErrors(['search' => $e->getMessage()], 'removeSearch');
        }

        return back()->with('status', "Removed: {$item->product->name}.");
    }

    public function note(Request $request, string $order): RedirectResponse
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']])['body'];
        $case = self::find($order);
        $case->notes()->create(['staff_user_id' => $request->user('staff')->id, 'body' => $body]);
        app(Notifier::class)->teamUpdate('case_updated', $case, $request->user('staff'), 'added a note');

        return redirect(route('ops.cases.show', [$order, 'tab' => 'notes']))->with('status', 'Note added.');
    }

    /** The author edits their own note (round 25). The earlier text is kept in the audit history; notes cannot be deleted. */
    public function updateNote(Request $request, string $order, int $note): RedirectResponse
    {
        $case = self::find($order);
        $item = $case->notes()->findOrFail($note);
        abort_unless($item->staff_user_id === $request->user('staff')->id, 403, 'Only the person who wrote a note can edit it.');
        $body = $request->validateWithBag('note'.$item->id, ['body' => ['required', 'string', 'max:5000']])['body'];
        if (trim($body) !== trim($item->body)) {
            $item->update(['body' => $body, 'edited_at' => now()]);
        }

        return redirect(route('ops.cases.show', [$order, 'tab' => 'notes']).'#note-'.$item->id)->with('status', 'Note updated.');
    }

    public function message(Request $request, string $order): RedirectResponse
    {
        abort_unless(Features::clientMessages(), 404);
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']])['body'];
        $staff = $request->user('staff');
        $case = self::find($order);
        $case->messages()->create(['author_type' => $staff->getMorphClass(), 'author_id' => $staff->id, 'body' => $body, 'read_by_staff_at' => now()]);
        app(Notifier::class)->messageToClient($case);
        app(Notifier::class)->teamUpdate('case_email_sent', $case, $staff, 'sent a message to the client');

        return redirect(route('ops.cases.show', [$order, 'tab' => 'notes']))->with('status', 'Message sent to the client.');
    }

    /** Full SSN / national ID, shown on request and logged (staff need it to run searches). */
    public function revealId(Request $request, string $order): JsonResponse
    {
        $order = self::find($order);
        Audit::event('national_id_viewed', $order->applicant);

        $applicant = $order->applicant;

        return response()->json(['value' => $applicant->formattedNationalId()]);
    }

    /**
     * Staff upload a file to the case (round 25): shared with the client (they see it under
     * Documents in the Client Portal) or kept internal. Up to 10 files at a time.
     */
    public function uploadDocuments(Request $request, string $order): RedirectResponse
    {
        $case = self::find($order);
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:'.config('screening.upload_max_kb'), 'mimes:'.implode(',', config('screening.upload_mimes'))],
            'share' => ['required', Rule::in(['client', 'internal'])],
        ], ['files.required' => 'Choose at least one file.', 'files.*.mimes' => 'Upload photos (JPG, PNG, HEIC, WEBP) or PDFs.', 'files.*.max' => 'Each file can be up to 10 MB.']);

        $category = $data['share'] === 'client' ? 'shared_by_staff' : 'staff_internal';
        $names = [];
        foreach ($request->file('files') as $file) {
            $doc = Document::store($case, $file, $category, $request->user('staff'));
            Audit::event($data['share'] === 'client' ? 'document_shared' : 'document_uploaded', $case, ['document' => $doc->uuid, 'category' => $category]);
            $names[] = $file->getClientOriginalName();
        }
        $n = count($names);

        return redirect()->route('ops.cases.show', [$case, 'tab' => 'documents'])->withFragment('files')
            ->with('status', $n.' '.str('file')->plural($n).($data['share'] === 'client' ? ' shared with the client.' : ' added (Data At Ease only).'));
    }

    /** Show or hide one file in the Client Portal (round 25): Client Can See, Yes or No. */
    public function documentVisibility(Request $request, string $order, string $document): RedirectResponse
    {
        $case = self::find($order);
        $doc = $case->documents()->where('uuid', $document)->firstOrFail();
        $visible = (bool) $request->validate(['client_visible' => ['required', 'boolean']])['client_visible'];
        $doc->update(['client_visible' => $visible]); // audited (Auditable)

        return redirect()->route('ops.cases.show', [$case, 'tab' => 'documents'])->withFragment('files')
            ->with('status', '“'.$doc->original_name.'” is now '.($visible ? 'visible to the client.' : 'hidden from the client.'));
    }

    public function document(Request $request, string $order, string $document): StreamedResponse
    {
        $order = self::find($order);
        $doc = Document::where('uuid', $document)->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('owner_type', 'order')->where('owner_id', $order->id))
            ->orWhere(fn ($q) => $q->where('owner_type', 'order_search')->whereIn('owner_id', $order->searches()->withTrashed()->pluck('id'))))->firstOrFail();
        Audit::event('document_downloaded', $order, ['document' => $doc->uuid]);

        // ?inline=1: shown in the on-screen viewer (images and PDFs only); otherwise downloaded.
        return FilePreview::response($doc, $request->boolean('inline'));
    }

    /** Blank authorization to print for an emergency fill by staff (CP-05b). */
    public function release(string $order): View
    {
        $order = self::find($order);
        $pages = $order->authorizationPages();

        return view('portal.orders.release', ['order' => $order, 'pages' => $pages, 'backUrl' => route('ops.cases.show', $order)]);
    }
}
