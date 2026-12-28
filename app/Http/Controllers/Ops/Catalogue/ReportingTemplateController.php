<?php

namespace App\Http\Controllers\Ops\Catalogue;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ResultTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Reporting Templates: ready-made text for the findings ("No record found ...").
 * Staff pick one from the Templates menu above a Details or Comment box while
 * entering results, and can still edit the text before saving.
 */
class ReportingTemplateController extends Controller
{
    public function index(Request $request): View
    {
        $product = $request->integer('product') ?: null;

        return view('ops.reporting-templates.index', [
            'templates' => ResultTemplate::with('product')
                ->when($product, fn ($q) => $q->where(fn ($w) => $w->where('product_id', $product)->orWhereNull('product_id')))
                ->orderByRaw('product_id is not null')->orderBy('product_id')->orderBy('sort')->orderBy('title')->get(),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'product' => $product,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ResultTemplate::create($this->validated($request, 'newTemplate') + ['created_by' => $request->user('staff')->id]);

        return to_route('ops.reporting-templates.index')->with('status', 'Template added. It is offered in the Templates menu when entering findings.');
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        $template = ResultTemplate::findOrFail($template);
        $template->update($this->validated($request, 'template'.$template->id));

        return to_route('ops.reporting-templates.index')->with('status', 'Template saved.');
    }

    public function destroy(int $template): RedirectResponse
    {
        ResultTemplate::findOrFail($template)->delete();

        return to_route('ops.reporting-templates.index')->with('status', 'Template deleted.');
    }

    private function validated(Request $request, string $bag): array
    {
        $data = $request->validateWithBag($bag, [
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['title' => 'name', 'body' => 'text', 'product_id' => 'search']);

        return ['product_id' => $data['product_id'] ?? null, 'title' => $data['title'], 'body' => $data['body'], 'sort' => $data['sort'] ?? 0, 'is_active' => $request->boolean('is_active', true)];
    }
}
