<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\ResultTemplate;
use App\Models\SearchAttempt;
use App\Models\StaffUser;
use App\Services\Billing;
use App\Services\CaseProcessing;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * One search of a case: findings with Save & Complete / Save & Keep Going
 * (OP-10/11), edit and delete (OP-12), reopen (OP-13), verification attempts
 * (OP-15), third-party fee (OP-18), assignment and the manual PDF upload (RP-03).
 */
class SearchController extends Controller
{
    private function load(string $order, int $search): array
    {
        $order = CaseController::find($order);
        $item = $order->searches()->with(['product.resultFields', 'product.requirements', 'results.entry', 'activity.staff', 'attempts.staff', 'uploads', 'assignee', 'completer'])->findOrFail($search);
        $item->setRelation('order', $order);

        return [$order, $item];
    }

    public function show(Request $request, string $order, int $search, CaseProcessing $processing): View
    {
        [$order, $item] = $this->load($order, $search);
        $entries = $processing->entriesFor($item);

        return view('ops.cases.search', [
            'order' => $order,
            'search' => $item,
            'entries' => $entries,
            'results' => $item->results->keyBy(fn ($r) => $r->applicant_entry_id ?? 0),
            'editingEntry' => $request->query('entry'),
            'reportingTemplates' => ResultTemplate::query()->for($item->product_id)->get(['id', 'title', 'body']),
            'staff' => StaffUser::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'requiredSections' => $item->product->requirements->pluck('section_key')->all(),
            'entriesBySection' => $order->entries()->get()->groupBy('section_key'),
        ]);
    }

    public function save(Request $request, string $order, int $search, CaseProcessing $processing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $staff = $request->user('staff');
        $complete = $request->input('save') === 'complete';
        $entry = $request->filled('entry_id') ? $processing->entriesFor($item)->firstWhere('id', $request->integer('entry_id')) : null;
        abort_if($request->filled('entry_id') && ! $entry, 404);

        $existing = $item->results->firstWhere('applicant_entry_id', $entry?->id);
        // Findings can be entered and changed by anyone who enters findings until the search is completed;
        // changing completed findings needs "Edit completed findings" (results.edit, round 26).
        abort_unless($staff->can('results.enter'), 403);
        abort_if($item->isCompleted() && $existing && ! $staff->can('results.edit'), 403, 'Your role cannot change completed findings.');

        // Changing findings of a completed search needs a reason (it returns to Ongoing unless completed again).
        $reason = null;
        if ($item->isCompleted() && $existing) {
            $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Give a reason for changing completed findings.'])['reason'];
        } elseif ($existing && $this->findingsChanged($existing->data ?? [], (array) $request->input('fields', []))) {
            // Round 26: changing saved (draft) findings needs a reason too; staff see it in the activity, clients never do.
            $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']],
                ['reason.required' => 'Give a reason for changing the saved findings.', 'reason.min' => 'Give a reason of at least 5 characters.'])['reason'];
        }

        try {
            $processing->saveResult($item, $entry, $request->input('fields', []), $complete, $staff, $reason);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('warning', $e->getMessage());
        }

        $item->refresh();
        $message = match (true) {
            $item->isCompleted() && $item->order->fresh()->status === 'completed' => 'Search completed. Every search is done, so the case is Completed and the full report is available.',
            $item->isCompleted() => 'Search completed. Its PDF report is available.',
            $complete => 'Saved as final. The search will be completed when every entry is finished.',
            default => 'Saved. The search stays Ongoing.',
        };

        return redirect()->route('ops.cases.search', [$order, $item->id])->with('status', $message);
    }

    /**
     * Whether saved findings are changed or cleared. Filling in a field that was still empty is
     * continuing the work, not a change, so it needs no reason (round 26).
     */
    private function findingsChanged(array $saved, array $input): bool
    {
        $norm = fn ($v) => is_array($v) ? implode('|', array_map(fn ($x) => trim((string) $x), $v)) : trim((string) $v);
        foreach ($saved as $key => $value) {
            if ($norm($value) !== '' && $norm($value) !== $norm($input[$key] ?? '')) {
                return true;
            }
        }

        return false;
    }

    public function destroyResult(Request $request, string $order, int $search, int $result, CaseProcessing $processing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $processing->deleteResult($item->results()->findOrFail($result), $request->user('staff'), $reason);

        return redirect()->route('ops.cases.search', [$order, $item->id])->with('status', 'Findings deleted. The search is Ongoing.');
    }

    public function reopen(Request $request, string $order, int $search, CaseProcessing $processing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $processing->reopenSearch($item, $request->user('staff'), $reason);

        return redirect()->route('ops.cases.search', [$order, $item->id])->with('status', 'Search reopened. Its report is unavailable until it is completed again.');
    }

    public function attempt(Request $request, string $order, int $search): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $data = $request->validate([
            'applicant_entry_id' => ['nullable', 'integer'],
            'method' => ['required', Rule::in(array_keys(SearchAttempt::METHODS))],
            'contact' => ['nullable', 'string', 'max:255'],
            'outcome' => ['required', Rule::in(array_keys(SearchAttempt::OUTCOMES))],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['applicant_entry_id'] ?? null) {
            abort_unless($order->entries()->whereKey($data['applicant_entry_id'])->exists(), 404);
        }
        $staff = $request->user('staff');
        $item->attempts()->create($data + ['staff_user_id' => $staff->id, 'attempted_at' => now()]);
        $item->log('attempt', $staff, SearchAttempt::METHODS[$data['method']].' · '.SearchAttempt::OUTCOMES[$data['outcome']]);

        return redirect(route('ops.cases.search', [$order, $item->id]).'#attempts')->with('status', 'Contact attempt logged.');
    }

    /**
     * The Billing card's one Save button (round 26): third-party fee, and for pricing managers the
     * quantity, base price and no charge. A reason is needed only when the price side changes.
     */
    public function fee(Request $request, string $order, int $search, CaseProcessing $processing, Billing $billing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $staff = $request->user('staff');
        $pricing = $staff->can('pricing.manage') && $request->has('quantity') && ! in_array($item->billing_status, ['draft', 'invoiced'], true);
        $data = $request->validate([
            'third_party_fee' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'third_party_note' => ['nullable', 'string', 'max:255'],
        ] + ($pricing ? [
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'unit_price' => [$item->unit_price === null ? 'nullable' : 'required', 'numeric', 'min:0', 'max:99999'],
            'no_charge' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ] : []), ['reason.required' => 'Give a reason for changing the quantity, base price or no charge.']);

        $priceChanged = $pricing && ((int) $data['quantity'] !== $item->quantity || (string) ($data['unit_price'] ?? '') !== '' && (float) $data['unit_price'] !== (float) $item->unit_price);
        $chargeChanged = $pricing && $request->boolean('no_charge') !== ($item->billing_status === 'no_charge');
        if (($priceChanged || $chargeChanged) && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 5) {
            return back()->withInput()->withErrors(['reason' => 'Give a reason (at least 5 characters) for changing the quantity, base price or no charge.']);
        }

        try {
            if ($priceChanged) {
                $billing->overrideSearch($item, (int) $data['quantity'], (string) ($data['unit_price'] ?? $item->unit_price ?? '0'), $staff, $data['reason']);
            }
            if ($chargeChanged) {
                $billing->setNoCharge($item->fresh(), $request->boolean('no_charge'), $staff, $data['reason']);
            }
        } catch (RuntimeException $e) {
            return back()->withInput()->with('warning', $e->getMessage());
        }
        $fee = $data['third_party_fee'] ?? null;
        $note = $data['third_party_note'] ?? null;
        if ((float) $fee !== (float) $item->third_party_fee || (string) $note !== (string) $item->third_party_note) {
            $processing->saveFee($item->fresh(), $fee, $note, $staff);
        }

        return redirect()->to(route('ops.cases.search', [$order, $item->id]).'#billing')->with('status', 'Billing saved.');
    }

    public function assign(Request $request, string $order, int $search, CaseProcessing $processing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $id = $request->validate(['assignee' => ['nullable', 'integer', Rule::exists('staff_users', 'id')]])['assignee'] ?? null;
        $processing->assignSearch($item, $id ? StaffUser::find($id) : null, $request->user('staff'));

        return back()->with('status', 'Assignment saved.');
    }

    /** Quantity and price override, or no charge (BL-11, BL-12). */
    public function billing(Request $request, string $order, int $search, Billing $billing): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:99999'],
            'no_charge' => ['boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        try {
            if ((int) $data['quantity'] !== $item->quantity || (float) $data['unit_price'] !== (float) $item->unit_price) {
                $billing->overrideSearch($item, (int) $data['quantity'], (string) $data['unit_price'], $request->user('staff'), $data['reason']);
            }
            $wantsNoCharge = $request->boolean('no_charge');
            if ($wantsNoCharge !== ($item->fresh()->billing_status === 'no_charge')) {
                $billing->setNoCharge($item->fresh(), $wantsNoCharge, $request->user('staff'), $data['reason']);
            }
        } catch (RuntimeException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('status', 'Billing for this search saved.');
    }

    /** Manual PDF for one search (RP-03/03a): only once the search is completed; replaces the automatic PDF for the client. */
    public function upload(Request $request, string $order, int $search): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        if (! $item->isCompleted()) {
            return back()->with('warning', 'A PDF can be uploaded once the search is completed.');
        }
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:20480']], ['file.mimes' => 'Upload a PDF file.']);
        $staff = $request->user('staff');

        $item->uploads()->get()->each->delete(); // replace
        $doc = Document::store($item, $request->file('file'), 'report_upload', $staff);
        $item->log('uploaded_pdf', $staff, $doc->original_name);
        Audit::event('report_uploaded', $order, ['search' => $item->product->name, 'document' => $doc->uuid]);

        return back()->with('status', 'PDF uploaded. The client now downloads this file for the search.');
    }

    public function removeUpload(Request $request, string $order, int $search): RedirectResponse
    {
        [$order, $item] = $this->load($order, $search);
        $staff = $request->user('staff');
        $item->uploads()->get()->each->delete();
        $item->log('removed_pdf', $staff);
        Audit::event('report_upload_removed', $order, ['search' => $item->product->name]);

        return back()->with('status', 'Uploaded PDF removed. The client gets the automatic PDF again.');
    }
}
