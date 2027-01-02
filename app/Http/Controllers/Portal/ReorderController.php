<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\OrderPlacement;
use App\Services\Reorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Reorder (round 26): find an earlier order by name, email or Order ID, adjust its searches, and place
 * a new order that reuses the applicant's details and answers. Scoped to the signed-in user's company.
 */
class ReorderController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user('client')->company;
        $search = trim((string) $request->query('q'));

        $orders = Order::forCompany($company)->with(['applicant', 'searches.product'])
            ->where('status', '!=', 'cancelled')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")
                ->orWhere('client_reference', 'like', "%{$search}%")
                // Every word must match the first name, last name or email ("samar desai" finds Samar Desai).
                ->orWhereHas('applicant', function ($a) use ($search) {
                    foreach (preg_split('/\s+/', $search) as $word) {
                        $a->where(fn ($w) => $w->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")->orWhere('email', 'like', "%{$word}%"));
                    }
                })))
            ->latest('id')->limit(20)->get();

        return view('portal.orders.reorder', ['orders' => $orders, 'search' => $search]);
    }

    public function show(Request $request, string $order): View
    {
        $source = $this->source($request, $order);
        $available = Product::active()->pluck('id')->all();
        $previous = $source->searches->pluck('product_id')->all();
        $onFile = $source->entries()->get()->groupBy('section_key')->map->count();

        return view('portal.orders.reorder-show', [
            'source' => $source,
            'products' => ProductCategory::group(Product::active()->ordered()->get()),
            'selected' => array_values(array_intersect($previous, $available)),
            'unavailable' => $source->searches->reject(fn ($s) => in_array($s->product_id, $available, true))->map(fn ($s) => $s->product?->name)->filter()->values(),
            'onFile' => $onFile,
            'covered' => $this->coveredSearches($source, $onFile),
        ]);
    }

    public function store(Request $request, string $order, Reorder $reorder, OrderPlacement $placement): RedirectResponse
    {
        $source = $this->source($request, $order);
        $user = $request->user('client');
        $company = $user->company;
        $data = $request->validate([
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
            'email' => ['required', 'email', 'max:255'],
            'fill_mode' => ['required', Rule::in(['applicant', 'client'])],
            'client_reference' => ['nullable', 'string', 'max:100'],
            'instructions' => [$company->setting('order_notes_required') ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['products.required' => 'Select at least one search.', 'instructions.required' => 'Please write a note for Data At Ease about this order.']);

        try {
            $new = $reorder->place($company, $user, $source, array_values(array_unique($data['products'])), $data['fill_mode'], $data['email'], $data['client_reference'] ?? null, $data['instructions'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['products' => $e->getMessage()]);
        }

        if ($data['fill_mode'] === 'client') {
            return redirect()->route('portal.orders.form.form', ['order' => $new->uuid])
                ->with('status', "Order {$new->reference} created from {$source->reference}. The details on file are filled in: complete anything missing and attach the new signed authorization.");
        }

        $result = $placement->sendInvitation($new, $user);

        return redirect()->route('portal.orders.show', $new)->with($result['sent'] ? 'status' : 'warning',
            "Order {$new->reference} created from {$source->reference}. The applicant fills in only what is missing and signs the new authorization. ".$result['message']);
    }

    /**
     * Searches of the earlier order whose details are all on file (round 27), named under the reused
     * details so a search without a form section of its own (e.g., OIG: personal details only) is listed too.
     *
     * @param  Collection<string, int>  $onFile
     * @return Collection<int, string>
     */
    private function coveredSearches(Order $source, $onFile)
    {
        $person = $source->applicant;
        if (! $person->date_of_birth && ! $person->national_id_last4) {
            return collect(); // every search needs the personal details
        }

        return $source->searches()->with('product.requirements')->get()
            ->filter(fn ($s) => $s->product && $s->product->requirements->every(
                fn ($r) => $r->section_key === 'identity' || ($onFile[$r->section_key] ?? 0) >= max(1, (int) $r->min_entries)))
            ->map(fn ($s) => $s->product->name)->unique()->values();
    }

    private function source(Request $request, string $uuid): Order
    {
        return Order::forCompany($request->user('client')->company_id)->where('uuid', $uuid)->where('status', '!=', 'cancelled')
            ->with(['applicant', 'searches.product'])->firstOrFail();
    }
}
