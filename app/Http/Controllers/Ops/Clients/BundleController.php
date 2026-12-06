<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\Bundle;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Named product bundles a client orders with one click. */
class BundleController extends Controller
{
    public function store(Request $request, Company $company): RedirectResponse
    {
        $data = $this->validated($request);
        $bundle = $company->bundles()->create(Arr::except($data, 'products') + ['created_by_type' => 'staff_user', 'created_by_id' => $request->user('staff')->id]);
        $bundle->products()->sync($data['products']);

        return to_route('ops.clients.show', [$company, 'tab' => 'bundles'])->with('status', "Cluster “{$bundle->name}” created.");
    }

    public function update(Request $request, Company $company, Bundle $bundle): RedirectResponse
    {
        $data = $this->validated($request);
        $bundle->update(Arr::except($data, 'products') + ['is_active' => $request->boolean('is_active')]);
        $bundle->products()->sync($data['products']);

        return to_route('ops.clients.show', [$company, 'tab' => 'bundles'])->with('status', "Cluster “{$bundle->name}” saved.");
    }

    public function destroy(Company $company, Bundle $bundle): RedirectResponse
    {
        $bundle->delete();

        return to_route('ops.clients.show', [$company, 'tab' => 'bundles'])->with('status', "Cluster “{$bundle->name}” removed.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bundle_price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', Rule::exists('products', 'id')->where('status', 'active')],
        ], ['products.required' => 'Choose at least one search for the cluster.']);
    }
}
