<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Packages: named groups of searches the client's administrators set up, so
 * a new order needs one click instead of ticking each search. Packages with a
 * fixed price are set up by Data At Ease and can only be changed by Data At Ease.
 */
class PackageController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.packages.index', [
            'packages' => $company->bundles()->with(['products', 'createdBy'])->orderByDesc('is_active')->orderBy('name')->get(),
            'products' => ProductCategory::group(Product::active()->ordered()->get()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('client');
        $data = $this->validated($request, 'newPackage', $user->company_id);
        $package = $user->company->bundles()->create([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => true,
            'created_by_type' => $user->getMorphClass(), 'created_by_id' => $user->id,
        ]);
        $package->products()->sync($data['products']);

        return to_route('portal.packages.index')->with('status', "Package “{$package->name}” created. Choose it when you place a new order.");
    }

    public function update(Request $request, int $package): RedirectResponse
    {
        $user = $request->user('client');
        $bundle = $this->editable($request, $package);
        $data = $this->validated($request, 'package'.$bundle->id, $user->company_id, $bundle->id);
        $bundle->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $request->boolean('is_active')]);
        $bundle->products()->sync($data['products']);

        return to_route('portal.packages.index')->with('status', "Package “{$bundle->name}” saved.");
    }

    public function destroy(Request $request, int $package): RedirectResponse
    {
        $bundle = $this->editable($request, $package);
        $bundle->delete(); // past orders keep their searches

        return to_route('portal.packages.index')->with('status', "Package “{$bundle->name}” deleted.");
    }

    /** Only the company's own packages, and only those without a Data At Ease fixed price. */
    private function editable(Request $request, int $id): Bundle
    {
        $bundle = $request->user('client')->company->bundles()->findOrFail($id);
        abort_if($bundle->bundle_price !== null, 403, 'This package has a fixed price agreed upon with Data At Ease. Please contact Data At Ease to change it.');

        return $bundle;
    }

    private function validated(Request $request, string $bag, int $companyId, ?int $ignore = null): array
    {
        return $request->validateWithBag($bag, [
            'name' => ['required', 'string', 'max:120', Rule::unique('bundles', 'name')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($ignore)],
            'description' => ['nullable', 'string', 'max:255'],
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
        ], [
            'name.unique' => 'You already have a package with this name.',
            'products.required' => 'Select at least one search for the package.',
        ]);
    }
}
