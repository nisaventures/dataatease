<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Client-specific prices. Empty means "use the standard price". */
class ClientPricingController extends Controller
{
    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $changed = Audit::withReason($data['reason'], fn () => DB::transaction(function () use ($company, $data) {
            $existing = $company->clientPrices()->get()->keyBy('product_id');
            $changed = 0;

            foreach ($data['prices'] ?? [] as $productId => $value) {
                $current = $existing->get($productId);

                if ($value === null || $value === '') {
                    if ($current) {
                        $current->delete();
                        $changed++;
                    }

                    continue;
                }

                if (! $current) {
                    $company->clientPrices()->create(['product_id' => $productId, 'unit_price' => $value]);
                    $changed++;
                } elseif ((float) $current->unit_price !== (float) $value) {
                    $current->update(['unit_price' => $value]);
                    $changed++;
                }
            }

            return $changed;
        }));

        return to_route('ops.clients.show', [$company, 'tab' => 'pricing'])
            ->with('status', $changed ? "{$changed} price ".str('change')->plural($changed).' saved.' : 'No prices changed.');
    }
}
