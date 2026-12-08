<?php

namespace App\Http\Controllers;

use App\Models\PostalCode;
use App\Models\School;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ZIP → city/state (built-in US table, Geoapify for other countries) and
 * address autocomplete (Geoapify). The Geoapify key stays on the server:
 * browsers only ever talk to this application.
 */
class LookupController extends Controller
{
    public function postalCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'size:2'],
        ]);
        $country = strtoupper($data['country'] ?? 'US');
        $code = strtoupper(trim($data['code']));
        if ($country === 'US') {
            $code = substr(preg_replace('/\D/', '', $code), 0, 5);
        }

        $row = PostalCode::where('country_code', $country)->where('postal_code', $code)->first();
        if ($row) {
            return response()->json(['found' => true, 'city' => $row->place, 'state' => $row->state_code, 'state_name' => $row->state_name, 'source' => 'built-in']);
        }

        $result = $this->geoapify('/v1/geocode/search', ['postcode' => $code, 'filter' => 'countrycode:'.strtolower($country), 'limit' => 1]);
        $hit = $result[0] ?? null;

        return response()->json($hit
            ? ['found' => true, 'city' => $hit['city'], 'state' => $hit['state_code'] ?: $hit['state'], 'state_name' => $hit['state'], 'source' => 'geoapify']
            : ['found' => false]);
    }

    public function address(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:200'],
            'country' => ['nullable', 'string', 'size:2'],
        ]);

        $params = ['text' => $data['q'], 'limit' => 6];
        if (! empty($data['country'])) {
            $params['filter'] = 'countrycode:'.strtolower($data['country']);
        }

        return response()->json(['enabled' => (bool) config('services.geoapify.key'), 'results' => $this->geoapify('/v1/geocode/autocomplete', $params)]);
    }

    /** School, college or university names from the built-in list (nothing leaves the server). */
    public function school(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:120'],
            'country' => ['nullable', 'string', 'size:2'],
        ]);

        $results = School::suggest($data['q'], $data['country'] ?? null)->map(fn (School $s) => [
            'label' => $s->label(),
            'name' => $s->name,
            'city' => $s->city,
            'state' => $s->state,
            'country_code' => $s->country_code,
            'kind' => $s->kind === 'high_school' ? 'High school' : 'College or university',
        ])->values();

        return response()->json(['results' => $results]);
    }

    /** @return array<int, array<string, ?string>> */
    private function geoapify(string $path, array $params): array
    {
        $key = config('services.geoapify.key');
        if (! $key) {
            return [];
        }

        return Cache::remember('geoapify:'.md5($path.json_encode($params)), now()->addDay(), function () use ($path, $params, $key) {
            try {
                $response = Http::timeout(5)->get('https://api.geoapify.com'.$path, $params + ['format' => 'json', 'lang' => 'en', 'apiKey' => $key]);
            } catch (Throwable $e) {
                report($e);

                return [];
            }

            return collect($response->json('results', []))->map(fn (array $r) => [
                'label' => $r['formatted'] ?? null,
                'line1' => trim(($r['housenumber'] ?? '').' '.($r['street'] ?? '')) ?: ($r['address_line1'] ?? null),
                'city' => $r['city'] ?? $r['town'] ?? $r['village'] ?? null,
                'state' => $r['state'] ?? null,
                'state_code' => isset($r['state_code']) ? strtoupper($r['state_code']) : null,
                'postal_code' => $r['postcode'] ?? null,
                'country_code' => isset($r['country_code']) ? strtoupper($r['country_code']) : null,
            ])->all();
        });
    }
}
