<?php

namespace App\Services;

use App\Models\ApplicantEntry;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\SearchResult;
use App\Models\StaffUser;
use App\Services\Application\SectionSchema;
use App\Support\Audit;
use App\Support\DateFormat;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The status rules of case work (Part 5):
 *  - only Data At Ease staff move REQUESTED → ONGOING (searches follow);
 *  - "Save & Complete" finalises findings; when every finding a search needs is
 *    final, the search is COMPLETED; when every search is completed, so is the case;
 *  - "Save & Keep Going", editing or deleting findings of a completed search
 *    returns it to ONGOING, and the case follows;
 *  - reopening a search or the case is recorded with a reason; reopening the
 *    case reopens the package only and leaves completed searches completed.
 * Every action is attributed to the staff member (OP-23a) and audited.
 */
class CaseProcessing
{
    public function __construct(private readonly Notifier $notifier) {}

    public function moveToOngoing(Order $order, StaffUser $staff): bool
    {
        if ($order->status !== 'requested') {
            return false;
        }

        DB::transaction(function () use ($order, $staff) {
            $order->forceFill(['ongoing_at' => now()])->save();
            $order->transitionTo('ongoing', 'Moved to Ongoing', $staff);
            foreach ($order->searches()->where('status', 'requested')->get() as $search) {
                $search->update(['status' => 'ongoing', 'started_at' => now()]);
                $search->log('started', $staff);
            }
        });
        // Searches may already have been completed while the case was Requested.
        if ($this->completeOrderIfReady($order->fresh(), $staff)) {
            $this->notifier->orderCompleted($order->fresh());
        }

        return true;
    }

    public function assign(Order $order, ?StaffUser $assignee, StaffUser $staff): void
    {
        $order->update(['assigned_to' => $assignee?->id]);
        Audit::event('case_assigned', $order, ['to' => $assignee?->name ?? 'Unassigned'], actor: $staff);
        $this->notifier->assigned($order, null, $assignee, $staff);
    }

    public function assignSearch(OrderSearch $search, ?StaffUser $assignee, StaffUser $staff): void
    {
        $search->update(['assigned_to' => $assignee?->id]);
        $search->log('assigned', $staff, $assignee?->name ?? 'Unassigned');
        $this->notifier->assigned($search->order, $search, $assignee, $staff);
    }

    /**
     * Save findings for a search (or one applicant entry of a per-entry search).
     *
     * @throws ValidationException
     */
    public function saveResult(OrderSearch $search, ?ApplicantEntry $entry, array $input, bool $complete, StaffUser $staff, ?string $reason = null): SearchResult
    {
        $this->assertWorkable($search);
        $fields = $search->product->resultFields;
        [$data, $labels] = $this->validateFindings($fields, $input, $complete);

        return DB::transaction(function () use ($search, $entry, $data, $labels, $complete, $staff, $fields, $reason) {
            $flagField = $fields->firstWhere('is_record_flag', true);
            $recordFound = $flagField && isset($data[$flagField->key]) ? $data[$flagField->key] === 'yes' : null;

            $result = $search->results()->where('applicant_entry_id', $entry?->id)->first();
            $wasFinal = $result?->isFinal();
            $values = ['data' => $data, 'labels' => $labels, 'record_found' => $recordFound, 'updated_by' => $staff->id,
                'state' => $complete ? 'final' : 'draft', 'finalised_at' => $complete ? now() : null];

            Audit::withReason($reason, function () use (&$result, $search, $entry, $values, $staff) {
                $result ? $result->update($values) : $result = $search->results()->create($values + ['applicant_entry_id' => $entry?->id, 'entered_by' => $staff->id]);
            });

            $label = $entry ? $this->entryLabel($search, $entry) : null;
            $search->log($wasFinal !== null ? 'edited' : 'entered', $staff, $wasFinal !== null && $reason ? ($label ? $label.' · ' : '').$reason : $label);
            if ($search->order->status === 'requested') {
                $this->moveToOngoing($search->order, $staff); // findings entered: the case is being worked on
                $search->refresh();
            }
            if ($search->status === 'requested') {
                $search->update(['status' => 'ongoing', 'started_at' => now()]);
            }

            if ($complete) {
                if ($wasFinal !== null && $search->fresh()->isCompleted()) {
                    $this->team($search->order, $staff, 'changed the completed findings of the '.$search->product->name.' search', $reason);
                }
                $this->completeIfReady($search, $staff);
            } else {
                $search->log('saved_ongoing', $staff, $wasFinal === true ? $reason : null);
                $this->returnToOngoing($search, $staff, $reason);
            }

            return $result;
        });
    }

    public function deleteResult(SearchResult $result, StaffUser $staff, string $reason): void
    {
        $search = $result->search;
        DB::transaction(function () use ($result, $search, $staff, $reason) {
            Audit::withReason($reason, fn () => $result->delete());
            $search->log('deleted', $staff, $reason);
            $this->returnToOngoing($search, $staff, $reason);
            $this->refreshRecordFound($search);
        });
    }

    public function reopenSearch(OrderSearch $search, StaffUser $staff, string $reason): void
    {
        if (! $search->isCompleted()) {
            return;
        }
        DB::transaction(function () use ($search, $staff, $reason) {
            Audit::withReason($reason, fn () => $search->update(['status' => 'ongoing', 'completed_at' => null, 'completed_by' => null, 'reopen_count' => $search->reopen_count + 1]
                + (in_array($search->billing_status, ['invoiced', 'changed_after_invoice'], true) ? ['billing_status' => 'reopened_after_invoice'] : [])));
            $search->log('reopened', $staff, $reason);
            $this->reopenOrderIfCompleted($search->order, $staff, $reason);
        });
        $this->team($search->order, $staff, 'reopened the '.$search->product->name.' search', $reason);
        $this->notifier->reportReopened($search->order, $search->product->name);
    }

    /**
     * Reopens the package only: the case returns to Ongoing so searches can be
     * added, removed or managed. Completed searches stay completed; a search
     * that needs more work is reopened on its own (reopenSearch).
     */
    public function reopenCase(Order $order, StaffUser $staff, string $reason): void
    {
        if ($order->status !== 'completed') {
            return;
        }
        DB::transaction(fn () => $this->reopenOrderIfCompleted($order, $staff, $reason));
        $this->notifier->reportReopened($order, 'the Employment Screening report');
        $this->team($order, $staff, 'reopened the case', $reason);
    }

    /** Completes a reopened case whose searches are all completed (nothing more to change). */
    public function completeCase(Order $order, StaffUser $staff): bool
    {
        $completed = DB::transaction(fn () => $this->completeOrderIfReady($order, $staff));
        if ($completed) {
            $this->notifier->orderCompleted($order->fresh());
            $this->team($order, $staff, 'completed the case');
        }

        return $completed;
    }

    /** Super Admin may add searches at any status (OP-14a). */
    public function addSearches(Order $order, array $productIds, StaffUser $staff, string $reason): array
    {
        $added = [];
        DB::transaction(function () use ($order, $productIds, $staff, $reason, &$added) {
            $existing = $order->searches()->pluck('product_id')->all();
            $status = in_array($order->status, ['ongoing', 'completed'], true) ? 'ongoing' : 'requested';
            foreach (Product::active()->whereIn('id', $productIds)->whereNotIn('id', $existing)->get() as $product) {
                $trashed = $order->searches()->withTrashed()->where('product_id', $product->id)->first();
                $values = ['status' => $status, 'unit_price' => $product->priceFor($order->company), 'completed_at' => null, 'completed_by' => null,
                    'started_at' => $status === 'ongoing' ? now() : null, 'record_found' => null];
                Audit::withReason($reason, function () use (&$search, $trashed, $order, $product, $values) {
                    if ($trashed) {
                        $trashed->restore();
                        $trashed->update($values);
                        $search = $trashed;
                    } else {
                        $search = $order->searches()->create($values + ['product_id' => $product->id]);
                    }
                });
                $search->log('added', $staff, $reason);
                $added[] = $product->name;
            }
            if ($added) {
                $this->reopenOrderIfCompleted($order->fresh(), $staff, $reason);
            }
        });
        if ($added) {
            $this->team($order, $staff, 'added '.Arr::join($added, ', ', ' and '), $reason);
        }

        return $added;
    }

    public function removeSearch(OrderSearch $search, StaffUser $staff, string $reason): void
    {
        $order = $search->order;
        if ($order->searches()->count() <= 1) {
            throw new RuntimeException('A case needs at least one search.');
        }
        $completed = false;
        DB::transaction(function () use ($search, $order, $staff, $reason, &$completed) {
            $search->log('removed', $staff, $reason);
            Audit::withReason($reason, fn () => $search->delete());
            $completed = $this->completeOrderIfReady($order->fresh(), $staff);
        });
        $this->team($order, $staff, 'removed the '.$search->product->name.' search', $reason);
        if ($completed) {
            $this->notifier->orderCompleted($order->fresh());
        }
    }

    public function saveFee(OrderSearch $search, ?string $amount, ?string $note, StaffUser $staff): void
    {
        $search->update(['third_party_fee' => $amount === null || $amount === '' ? null : $amount, 'third_party_note' => $note ?: null]);
        $search->log('fee', $staff, ($amount !== null && $amount !== '' ? '$'.number_format((float) $amount, 2) : 'Cleared').($note ? ' · '.Str::ucfirst($note) : ''));
        app(Billing::class)->feeChanged($search, $staff);
    }

    // ------------------------------------------------------------------ rules

    /** Entries a per-entry search verifies (each employer, school, ...). */
    public function entriesFor(OrderSearch $search)
    {
        $section = $search->entrySection();

        return $section ? $search->order->entries()->where('section_key', $section)->get() : collect();
    }

    private function completeIfReady(OrderSearch $search, StaffUser $staff): void
    {
        $search->refresh();
        $entries = $this->entriesFor($search);
        $finals = $search->results()->where('state', 'final')->get();

        $ready = $entries->isNotEmpty()
            ? $entries->every(fn ($e) => $finals->contains('applicant_entry_id', $e->id))
            : $finals->whereNull('applicant_entry_id')->isNotEmpty();

        $this->refreshRecordFound($search);
        if (! $ready) {
            return;
        }
        if ($search->isCompleted()) {
            if ($this->completeOrderIfReady($search->order->fresh(), $staff)) {
                $this->notifier->orderCompleted($search->order->fresh());
            }

            return;
        }

        $search->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $staff->id]);
        $search->log('completed', $staff);
        $caseDone = $this->completeOrderIfReady($search->order->fresh(), $staff);
        $this->team($search->order, $staff, 'completed the '.$search->product->name.' search'.($caseDone ? ', which completed the case' : ''));
        $this->notifier->searchCompleted($search); // "order completed" instead when it was the last search
    }

    /** A "Case Updates from the Team" notification, with the reason when there is one. */
    private function team(Order $order, StaffUser $staff, string $what, ?string $reason = null): void
    {
        $reason = trim((string) $reason);
        $this->notifier->teamUpdate('case_updated', $order, $staff, $what.($reason !== '' ? ' (reason: '.rtrim(Str::limit($reason, 160), '.').')' : ''));
    }

    /** Completes the case when every search is completed; true when it did. */
    private function completeOrderIfReady(Order $order, StaffUser $staff): bool
    {
        $searches = $order->searches()->get();
        if ($order->status === 'ongoing' && $searches->isNotEmpty() && $searches->every(fn ($s) => $s->isCompleted())) {
            $order->forceFill(['completed_at' => now()])->save();
            $order->transitionTo('completed', 'All searches completed', $staff);

            return true;
        }

        return false;
    }

    private function returnToOngoing(OrderSearch $search, StaffUser $staff, ?string $reason): void
    {
        if ($search->isCompleted()) {
            $search->update(['status' => 'ongoing', 'completed_at' => null, 'completed_by' => null, 'reopen_count' => $search->reopen_count + 1]
                + (in_array($search->billing_status, ['invoiced', 'changed_after_invoice'], true) ? ['billing_status' => 'reopened_after_invoice'] : []));
            $search->log('reopened', $staff, $reason ?? 'Findings changed');
            $this->team($search->order, $staff, 'reopened the '.$search->product->name.' search to change its findings', $reason);
            $this->notifier->reportReopened($search->order, $search->product->name);
        }
        $this->reopenOrderIfCompleted($search->order->fresh(), $staff, $reason ?? 'Findings changed');
    }

    private function reopenOrderIfCompleted(Order $order, StaffUser $staff, string $reason): void
    {
        if ($order->status === 'completed') {
            $order->forceFill(['completed_at' => null, 'reopen_count' => $order->reopen_count + 1]
                + ($order->bundle_billing_status === 'invoiced' ? ['bundle_billing_status' => 'reopened_after_invoice'] : []))->save();
            $order->transitionTo('ongoing', 'Reopened: '.$reason, $staff);
        }
    }

    public function refreshRecordFound(OrderSearch $search): void
    {
        $flags = $search->results()->where('state', 'final')->pluck('record_found');
        $search->update(['record_found' => $flags->isEmpty() ? null : $flags->contains(true)]);
    }

    private function assertWorkable(OrderSearch $search): void
    {
        if (in_array($search->order->status, ['invited', 'cancelled'], true)) {
            throw new RuntimeException('Findings can be entered once the applicant has submitted the form.');
        }
    }

    private function entryLabel(OrderSearch $search, ApplicantEntry $entry): string
    {
        return (new SectionSchema($entry->section_key))->summary($entry->data);
    }

    /**
     * Validate findings against the product's result form. Required fields only
     * apply to "Save & Complete"; drafts may be partial.
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public function validateFindings($fields, array $input, bool $complete): array
    {
        $rules = [];
        $values = [];
        foreach ($fields as $field) {
            $value = $input[$field->key] ?? null;
            if ($field->type === 'end_date' && ! empty($input[$field->key.'__current'])) {
                $value = 'present'; // "Currently employed" ticked: no end date
            } elseif (in_array($field->type, ['date', 'end_date'], true) && $value) {
                $value = DateFormat::toIso($value);
            }
            $values[$field->key] = is_string($value) ? trim($value) : $value;
            $base = [$complete && $field->is_required ? 'required' : 'nullable'];
            $rules[$field->key] = array_merge($base, match ($field->type) {
                'yes_no' => [Rule::in(['yes', 'no'])],
                'select' => [Rule::in($field->options ?? [])],
                'date' => ['date'],
                'end_date' => $values[$field->key] === 'present' ? [Rule::in(['present'])] : ['date'],
                'number' => ['numeric'],
                'textarea' => ['string', 'max:20000'],
                default => ['string', 'max:2000'],
            });
        }

        Validator::make($values, $rules, ['*.date' => 'Enter the date as '.DateFormat::placeholder().'.'],
            $fields->mapWithKeys(fn ($f) => [$f->key => mb_strtolower($f->label)])->all())->validate();

        $data = array_filter($values, fn ($v) => $v !== null && $v !== '');

        return [$data, $fields->mapWithKeys(fn ($f) => [$f->key => $f->label])->all()];
    }
}
