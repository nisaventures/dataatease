<?php

namespace App\Http\Controllers\Ops\Cases;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Services\Application\SectionSchema;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Data At Ease staff add, edit or delete applicant entries at any time (OP-14).
 * The applicant's original answers stay in original_data; a reason is required.
 */
class ApplicantController extends Controller
{
    private function sections(): array
    {
        return array_values(array_diff(array_keys(config('screening.sections')), ['documents']));
    }

    public function edit(Request $request, string $order, string $section): View
    {
        $order = CaseController::find($order);
        abort_unless(in_array($section, $this->sections(), true), 404);
        $schema = new SectionSchema($section);
        $entries = $section === 'identity' ? collect() : $order->entries()->where('section_key', $section)->get();

        $editing = null;
        $values = [];
        if ($section === 'identity') {
            $values = $order->applicant->only(array_keys($schema->fields()));
            $values['national_id'] = null;
        } elseif (! $schema->isRepeatable()) {
            $editing = $entries->first();
            $values = $editing?->data ?? [];
        } elseif ($request->query('entry')) {
            $editing = $request->query('entry') === 'new' ? null : $entries->firstWhere('id', (int) $request->query('entry'));
            abort_if($request->query('entry') !== 'new' && ! $editing, 404);
            $values = $editing?->data ?? [];
        }

        return view('ops.cases.edit-section', [
            'order' => $order, 'section' => $section, 'schema' => $schema, 'entries' => $entries, 'editing' => $editing, 'values' => $values,
            'showForm' => $section === 'identity' || ! $schema->isRepeatable() || $request->query('entry'),
            'storedId' => $order->applicant->maskedNationalId(), 'countries' => Country::forSelect()->get(),
        ]);
    }

    public function save(Request $request, string $order, string $section): RedirectResponse
    {
        $order = CaseController::find($order);
        abort_unless(in_array($section, $this->sections(), true), 404);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $schema = new SectionSchema($section);
        $staff = $request->user('staff');

        Audit::withReason($reason, function () use ($request, $order, $section, $schema, $staff) {
            if ($section === 'identity') {
                $order->applicant->fill($schema->validate($request->all(), ['national_id' => $order->applicant->national_id]))->save();

                return;
            }
            $clean = $schema->validate($request->all());
            $entry = $request->integer('entry_id') ? $order->entries()->where('section_key', $section)->findOrFail($request->integer('entry_id'))
                : (! $schema->isRepeatable() ? $order->entries()->where('section_key', $section)->first() : null);
            $entry ? $entry->update(['data' => $clean]) : $order->entries()->create([
                'section_key' => $section, 'data' => $clean, 'entered_by_type' => $staff->getMorphClass(), 'entered_by_id' => $staff->id,
                'sort' => (int) $order->entries()->where('section_key', $section)->max('sort') + 1,
            ]);
            Audit::event('applicant_information_changed', $order, ['section' => $section]);
        });

        return redirect()->route($schema->isRepeatable() && $section !== 'identity' ? 'ops.cases.applicant' : 'ops.cases.show',
            $schema->isRepeatable() && $section !== 'identity' ? [$order, $section] : [$order, 'tab' => 'applicant'])->with('status', $schema->label().' saved.');
    }

    public function destroy(Request $request, string $order, string $section, int $entry): RedirectResponse
    {
        $order = CaseController::find($order);
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $model = $order->entries()->where('section_key', $section)->findOrFail($entry);
        Audit::withReason($reason, fn () => $model->delete());

        return redirect()->route('ops.cases.applicant', [$order, $section])->with('status', 'Entry deleted. Its original stays in the audit history.');
    }
}
