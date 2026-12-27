<?php

namespace App\Http\Controllers\Ops\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConsentDocument;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Audit;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Product catalogue: what each search needs from the applicant, the result
 * form staff complete, its consents and its standard price. Products are
 * retired, never deleted.
 */
class ProductController extends Controller
{
    public const TABS = ['details' => 'Details', 'applicant' => 'Applicant Information', 'results' => 'Result Form', 'history' => 'History'];

    public function index(Request $request): View
    {
        $status = $request->query('status', 'active');
        $category = $request->query('category');
        $search = trim((string) $request->query('q'));

        $products = Product::query()
            ->withCount(['requirements', 'resultFields'])
            ->when(in_array($status, ['draft', 'active', 'retired'], true), fn ($q) => $q->where('status', $status))
            ->when(array_key_exists((string) $category, ProductCategory::labels()), fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
            ->ordered()
            ->get();

        return view('ops.products.index', compact('products', 'status', 'category', 'search'));
    }

    public function create(): View
    {
        return view('ops.products.create', [
            'product' => new Product(['category' => 'other', 'status' => 'draft', 'currency' => config('screening.currency')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDetails($request);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create($data + [
                'code' => $this->uniqueCode($data['name']),
                'status' => 'draft',
                'currency' => config('screening.currency'),
                'sort' => (int) Product::max('sort') + 10,
            ]);

            // Every search starts with the standard "record found" result form and the FCRA consents.
            foreach ([
                ['key' => 'record_found', 'label' => 'Record Found', 'type' => 'yes_no', 'is_required' => true, 'is_record_flag' => true, 'sort' => 10],
                ['key' => 'details', 'label' => 'Details', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false, 'sort' => 20],
                ['key' => 'comment', 'label' => 'Comment', 'type' => 'textarea', 'is_required' => false, 'is_record_flag' => false, 'sort' => 30],
            ] as $field) {
                $product->resultFields()->create($field);
            }
            $product->consents()->sync(ConsentDocument::whereIn('key', ['fcra_disclosure', 'fcra_authorization'])->pluck('id'));

            return $product;
        });

        return to_route('ops.products.edit', $product)->with('status', "“{$product->name}” created as a draft. Configure it, then activate it.");
    }

    public function edit(Request $request, Product $product): View
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'details';
        $product->load(['requirements', 'resultFields', 'consents']);

        return view('ops.products.edit', [
            'product' => $product,
            'tab' => $tab,
            'tabs' => self::TABS,
            'consents' => ConsentDocument::where('is_active', true)->orderBy('title')->get(),
            'logs' => $tab === 'history' ? $this->history($product) : collect(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validateDetails($request, $product);
        $priceChanged = $this->priceChanged($product->standard_price, $data['standard_price'] ?? null);

        if ($priceChanged) {
            $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Give a reason for changing the standard price.']);
        }

        Audit::withReason($request->input('reason'), fn () => DB::transaction(function () use ($product, $data) {
            $product->update(Arr::except($data, 'consents'));
            $product->consents()->sync($data['consents'] ?? []);
        }));

        return to_route('ops.products.edit', $product)->with('status', 'Product saved.');
    }

    /** Which applicant sections the product needs, with entry and history rules. */
    public function updateRequirements(Request $request, Product $product): RedirectResponse
    {
        $sections = array_keys(config('screening.sections'));
        $data = $request->validate([
            'sections' => ['array'],
            'sections.*.enabled' => ['nullable', 'boolean'],
            'sections.*.min_entries' => ['nullable', 'integer', 'min:0', 'max:50'],
            'sections.*.max_entries' => ['nullable', 'integer', 'min:1', 'max:50', 'gte:sections.*.min_entries'],
            'sections.*.years_history' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        DB::transaction(function () use ($product, $data, $sections) {
            foreach ($sections as $key) {
                $row = $data['sections'][$key] ?? [];
                $existing = $product->requirements()->where('section_key', $key)->first();

                if (empty($row['enabled'])) {
                    $existing?->delete();

                    continue;
                }

                $values = [
                    'min_entries' => (int) ($row['min_entries'] ?? 1),
                    'max_entries' => $row['max_entries'] ?? null,
                    'years_history' => $row['years_history'] ?? null,
                ];
                $existing ? $existing->update($values) : $product->requirements()->create(['section_key' => $key] + $values);
            }
        });

        return to_route('ops.products.edit', [$product, 'tab' => 'applicant'])->with('status', 'Applicant information requirements saved.');
    }

    /** Activate, retire or reactivate. Retired products stay on past orders but cannot be ordered. */
    public function updateStatus(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'retired'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if ($data['status'] === 'active' && $product->resultFields()->count() === 0) {
            return back()->withErrors(['status' => 'Add at least one result field before activating.']);
        }

        Audit::withReason($data['reason'], fn () => $product->update(['status' => $data['status']]));

        return to_route('ops.products.edit', $product)->with('status', $data['status'] === 'active' ? 'Product is now available to order.' : 'Product retired. Past orders keep showing it.');
    }

    private function validateDetails(Request $request, ?Product $product = null): array
    {
        // Names are stored in Title Case, so the duplicate check compares the Title Case form.
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Text::title(trim($request->input('name')))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('products', 'name')->ignore($product?->id)->whereNull('deleted_at')],
            'category' => ['required', Rule::in(array_keys(ProductCategory::choices($product?->category)))],
            'description' => ['nullable', 'string', 'max:2000'],
            'per_entry' => ['boolean'],
            'turnaround_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'source_url' => ['nullable', 'url:https', 'max:500'],
            'standard_price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'consents' => ['array'],
            'consents.*' => ['integer', Rule::exists('consent_documents', 'id')],
        ]) + ['per_entry' => $request->boolean('per_entry')];
    }

    private function priceChanged(mixed $old, mixed $new): bool
    {
        return ($old === null) !== ($new === null || $new === '') || ($old !== null && (float) $old !== (float) $new);
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 50, '');
        $code = $base;
        for ($i = 2; Product::withTrashed()->where('code', $code)->exists(); $i++) {
            $code = "{$base}_{$i}";
        }

        return $code;
    }

    private function history(Product $product)
    {
        $fieldIds = $product->resultFields()->pluck('id');
        $requirementIds = $product->requirements()->pluck('id');

        return AuditLog::where(fn ($q) => $q->where('auditable_type', 'product')->where('auditable_id', $product->id))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'product_result_field')->whereIn('auditable_id', $fieldIds))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'product_requirement')->whereIn('auditable_id', $requirementIds))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'product_result_field')->where('new_values->product_id', $product->id))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'product_result_field')->where('old_values->product_id', $product->id))
            ->orWhere(fn ($q) => $q->where('auditable_type', 'product_requirement')->where('old_values->product_id', $product->id))
            ->latest('id')->limit(50)->get();
    }
}
