<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Order;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Services\Application\ApplicationContext;
use App\Services\Application\ApplicationForm;
use App\Services\Application\SectionSchema;
use App\Services\Notifier;
use App\Services\OrderPlacement;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Changes a client may make to their own order (CP-04, CP-06):
 *  - applicant information only while the order is REQUESTED;
 *  - removing searches while INVITED or REQUESTED;
 *  - adding searches until the order is COMPLETED (also while ONGOING);
 *  - the applicant's email while the form is still awaited.
 * The applicant's original answers are kept; only the current values change.
 */
class OrderEditController extends Controller
{
    private function order(Request $request, string $uuid): Order
    {
        return Order::forCompany($request->user('client')->company_id)->with(['applicant', 'company', 'formVersion'])
            ->where('uuid', $uuid)->firstOrFail();
    }

    private function form(Order $order, Request $request): ApplicationForm
    {
        return new ApplicationForm(new ApplicationContext($order, 'client', $request->user('client'), 'portal.orders.form.', ['order' => $order->uuid]));
    }

    /** Sections of this order the client can correct (personal details, address, and those the searches need). */
    private function sections(Order $order, Request $request): array
    {
        $required = array_keys($this->form($order, $request)->requirements());

        return array_values(array_unique(array_merge(['identity', 'address'], array_diff($required, ['documents']))));
    }

    private function guardRequested(Order $order): ?RedirectResponse
    {
        return $order->status === 'requested' ? null
            : redirect()->route('portal.orders.show', $order)->with('warning', $order->status === 'invited'
                ? 'The applicant has not submitted the form yet. Their answers can be changed in the form itself.'
                : 'Data At Ease is currently processing this order; therefore, further modifications are no longer possible. Please contact Data At Ease to request any changes.');
    }

    // ------------------------------------------------------------------ applicant information

    public function editSection(Request $request, string $order, string $section): View|RedirectResponse
    {
        $order = $this->order($request, $order);
        if ($redirect = $this->guardRequested($order)) {
            return $redirect;
        }
        abort_unless(in_array($section, $this->sections($order, $request), true), 404);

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

        return view('portal.orders.edit-section', [
            'order' => $order, 'section' => $section, 'schema' => $schema, 'entries' => $entries,
            'editing' => $editing, 'values' => $values, 'showForm' => $section === 'identity' || ! $schema->isRepeatable() || $request->query('entry'),
            'storedId' => $order->applicant->maskedNationalId(), 'countries' => Country::forSelect()->get(),
        ]);
    }

    public function saveSection(Request $request, string $order, string $section): RedirectResponse
    {
        $order = $this->order($request, $order);
        if ($redirect = $this->guardRequested($order)) {
            return $redirect;
        }
        abort_unless(in_array($section, $this->sections($order, $request), true), 404);
        $schema = new SectionSchema($section);
        $user = $request->user('client');

        if ($section === 'identity') {
            $clean = $schema->validate($request->all(), ['national_id' => $order->applicant->national_id]);
            $order->applicant->fill($clean)->save();
        } else {
            $clean = $schema->validate($request->all());
            $entryId = $request->integer('entry_id');
            $entry = $entryId ? $order->entries()->where('section_key', $section)->findOrFail($entryId)
                : (! $schema->isRepeatable() ? $order->entries()->where('section_key', $section)->first() : null);

            $entry ? $entry->update(['data' => $clean]) : $order->entries()->create([
                'section_key' => $section, 'data' => $clean,
                'entered_by_type' => $user->getMorphClass(), 'entered_by_id' => $user->id,
                'sort' => (int) $order->entries()->where('section_key', $section)->max('sort') + 1,
            ]);
        }

        Audit::event('applicant_information_changed', $order, ['section' => $section]);

        return redirect()->route($schema->isRepeatable() && $section !== 'identity' ? 'portal.orders.edit-section' : 'portal.orders.show', $schema->isRepeatable() && $section !== 'identity' ? [$order, $section] : $order)
            ->with('status', $schema->label().' saved.');
    }

    public function destroyEntry(Request $request, string $order, string $section, int $entry): RedirectResponse
    {
        $order = $this->order($request, $order);
        if ($redirect = $this->guardRequested($order)) {
            return $redirect;
        }
        $order->entries()->where('section_key', $section)->findOrFail($entry)->delete();
        Audit::event('applicant_information_changed', $order, ['section' => $section, 'removed_entry' => $entry]);

        return redirect()->route('portal.orders.edit-section', [$order, $section])->with('status', 'Removed.');
    }

    // ------------------------------------------------------------------ searches

    public function addSearches(Request $request, string $order): RedirectResponse
    {
        $order = $this->order($request, $order);
        if (! $order->clientCanAddSearches()) {
            return redirect()->route('portal.orders.show', $order)->with('warning', 'This order is completed, so searches can no longer be added. Please contact Data At Ease to request any changes.');
        }
        $data = $request->validate([
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
        ], ['products.required' => 'Choose at least one search to add.']);

        $existing = $order->searches()->pluck('product_id')->all();
        $ongoing = $order->status === 'ongoing'; // Data At Ease is already working: the new search starts right away
        $user = $request->user('client');
        $added = [];
        foreach (Product::active()->whereIn('id', $data['products'])->whereNotIn('id', $existing)->get() as $product) {
            $values = ['status' => $ongoing ? 'ongoing' : 'requested', 'unit_price' => $product->priceFor($order->company),
                'started_at' => $ongoing ? now() : null, 'completed_at' => null, 'completed_by' => null, 'record_found' => null];
            $search = $order->searches()->withTrashed()->where('product_id', $product->id)->first();
            if ($search) {
                $search->restore();
                $search->update($values);
            } else {
                $search = $order->searches()->create($values + ['product_id' => $product->id]);
            }
            if ($ongoing) {
                $search->log('added', null, 'Added by the client ('.$user->name.') while the order was Ongoing');
            }
            $added[] = $product->name;
        }
        if ($added) {
            Audit::event('searches_added', $order, ['searches' => $added]);
            app(Notifier::class)->clientSearchesChanged($order, 'added', $added);
        }

        $missing = $this->missingInformation($order->fresh(), $request);

        return redirect()->route('portal.orders.show', $order)->with($missing ? 'warning' : 'status', ($added ? 'Added: '.implode(', ', $added).'.' : 'Nothing new was added.')
            .($missing ? ' Please add the information these searches need: '.implode(', ', $missing).'.' : ''));
    }

    public function removeSearch(Request $request, string $order, int $search): RedirectResponse
    {
        $order = $this->order($request, $order);
        if (! $order->isEditableByClient()) {
            return redirect()->route('portal.orders.show', $order)->with('warning', 'Data At Ease is currently processing this order, so searches can no longer be removed. Please contact Data At Ease to request any changes.');
        }
        /** @var OrderSearch $item */
        $item = $order->searches()->with('product')->findOrFail($search);

        if ($order->searches()->count() <= 1) {
            return back()->with('warning', 'An order needs at least one search.');
        }

        $item->delete();
        Audit::event('search_removed', $order, ['search' => $item->product->name]);
        app(Notifier::class)->clientSearchesChanged($order, 'removed', [$item->product->name]);

        return redirect()->route('portal.orders.show', $order)->with('status', "Removed: {$item->product->name}.");
    }

    /** Section labels whose minimum number of entries is not met (after adding searches to a submitted order). */
    public function missingInformation(Order $order, Request $request): array
    {
        if ($order->status !== 'requested') {
            return [];
        }
        $missing = [];
        foreach ($this->form($order, $request)->requirements() as $section => $rule) {
            if (in_array($section, ['identity', 'address', 'documents'], true)) {
                continue;
            }
            if ($order->entries()->where('section_key', $section)->count() < max(1, $rule['min'])) {
                $missing[$section] = config("screening.sections.{$section}.label");
            }
        }

        return $missing;
    }

    // ------------------------------------------------------------------ invitation

    public function changeEmail(Request $request, string $order, OrderPlacement $placement): RedirectResponse
    {
        $order = $this->order($request, $order);
        abort_unless($order->isAwaitingForm(), 403);
        $email = mb_strtolower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        $previous = $order->applicant->email;
        $order->applicant->update(['email' => $email]);
        Audit::event('applicant_email_changed', $order, ['from' => $previous, 'to' => $email]);
        $result = $placement->sendInvitation($order, $request->user('client'));

        return redirect()->route('portal.orders.show', $order)->with($result['sent'] ? 'status' : 'warning', 'Email changed. '.$result['message'].' Earlier links no longer work.');
    }

    /** Printable blank authorization for the applicant to sign (CP-05b). */
    public function release(Request $request, string $order): View
    {
        $order = $this->order($request, $order);
        $order->useCurrentConsentWording();
        $pages = $order->releasePages();
        Audit::event('release_form_printed', $order);

        return view('portal.orders.release', ['order' => $order, 'pages' => $pages]);
    }
}
