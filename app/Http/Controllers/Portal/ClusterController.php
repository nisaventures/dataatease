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
 * Clusters: named groups of searches the client's administrators set up, so
 * a new order needs one click instead of ticking each search. Clusters with a
 * fixed price are set up by Data At Ease and can only be changed by Data At Ease.
 */
class ClusterController extends Controller
{
    public function index(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.clusters.index', [
            'clusters' => $company->bundles()->with(['products', 'createdBy'])->orderByDesc('is_active')->orderBy('name')->get(),
            'products' => ProductCategory::group(Product::active()->ordered()->get()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('client');
        $data = $this->validated($request, 'newCluster', $user->company_id);
        $cluster = $user->company->bundles()->create([
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => true,
            'created_by_type' => $user->getMorphClass(), 'created_by_id' => $user->id,
        ]);
        $cluster->products()->sync($data['products']);

        return to_route('portal.clusters.index')->with('status', "Cluster “{$cluster->name}” created. Choose it when you place a new order.");
    }

    public function update(Request $request, int $cluster): RedirectResponse
    {
        $user = $request->user('client');
        $bundle = $this->editable($request, $cluster);
        $data = $this->validated($request, 'cluster'.$bundle->id, $user->company_id, $bundle->id);
        $bundle->update(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $request->boolean('is_active')]);
        $bundle->products()->sync($data['products']);

        return to_route('portal.clusters.index')->with('status', "Cluster “{$bundle->name}” saved.");
    }

    public function destroy(Request $request, int $cluster): RedirectResponse
    {
        $bundle = $this->editable($request, $cluster);
        $bundle->delete(); // past orders keep their searches

        return to_route('portal.clusters.index')->with('status', "Cluster “{$bundle->name}” deleted.");
    }

    /** Only the company's own clusters, and only those without a Data At Ease fixed price. */
    private function editable(Request $request, int $id): Bundle
    {
        $bundle = $request->user('client')->company->bundles()->findOrFail($id);
        abort_if($bundle->bundle_price !== null, 403, 'This cluster has a fixed price agreed upon with Data At Ease. Please contact Data At Ease to change it.');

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
            'name.unique' => 'You already have a cluster with this name.',
            'products.required' => 'Select at least one search for the cluster.',
        ]);
    }
}
