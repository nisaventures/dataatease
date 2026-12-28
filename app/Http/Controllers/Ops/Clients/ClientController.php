<?php

namespace App\Http\Controllers\Ops\Clients;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Country;
use App\Models\Product;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Client list and the Client Settings workspace (one page, several tabs).
 */
class ClientController extends Controller
{
    public const TABS = ['profile' => 'Profile', 'users' => 'Users', 'bundles' => 'Packages', 'pricing' => 'Pricing', 'settings' => 'Settings', 'activity' => 'Activity'];

    public function index(Request $request): View
    {
        $status = $request->query('status', 'active');
        $search = trim((string) $request->query('q'));

        $companies = Company::query()
            ->withCount(['users as active_users_count' => fn ($q) => $q->where('is_active', true)])
            ->when(in_array($status, ['active', 'suspended', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('legal_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('ops.clients.index', compact('companies', 'status', 'search'));
    }

    public function create(): View
    {
        return view('ops.clients.create', ['company' => new Company(['country_code' => 'US', 'max_users' => 3]), 'countries' => Country::forSelect()->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $notes = $request->validate(['order_notes' => ['nullable', Rule::in(['optional', 'required'])]])['order_notes'] ?? 'optional';
        $company = Company::create($this->validateProfile($request) + [
            'status' => 'active',
            'max_users' => $request->integer('max_users', 3),
            'settings' => ['order_notes_required' => $notes === 'required'] + Company::DEFAULT_SETTINGS,
        ]);

        return to_route('ops.clients.show', $company)->with('status', "{$company->name} was added. Invite their first user next.");
    }

    public function show(Request $request, Company $company): View
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'profile';

        $data = ['company' => $company, 'tab' => $tab, 'tabs' => self::TABS];

        $data += match ($tab) {
            'profile' => ['countries' => Country::forSelect()->get()],
            'users' => ['users' => $company->users()->with('roles')->orderByDesc('is_active')->orderBy('name')->get(),
                'roles' => config('roles.client.roles')],
            'bundles' => ['bundles' => $company->bundles()->with(['products', 'createdBy'])->orderBy('name')->get(),
                'products' => Product::active()->ordered()->get()],
            'pricing' => ['products' => Product::where('status', '!=', 'draft')->ordered()->get(),
                'prices' => $company->clientPrices()->pluck('unit_price', 'product_id')],
            'activity' => ['logs' => AuditLog::where('company_id', $company->id)->latest('id')->paginate(30)->withQueryString()],
            default => [],
        };

        return view('ops.clients.show', $data);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $company->update($this->validateProfile($request));

        return to_route('ops.clients.show', [$company, 'tab' => 'profile'])->with('status', 'Profile saved.');
    }

    /** Status, limits, security and notification settings. A reason is required. */
    public function updateSettings(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'closed'])],
            'max_users' => ['required', 'integer', 'min:1', 'max:500'],
            'require_two_factor' => ['boolean'],
            'notify' => ['array'],
            'notify.*' => ['boolean'],
            'order_notes' => ['nullable', Rule::in(['optional', 'required'])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $settings = $company->settings ?? [];
        foreach (array_keys(Company::DEFAULT_SETTINGS) as $key) {
            if (str_starts_with($key, 'notify_')) {
                $settings[$key] = (bool) ($data['notify'][$key] ?? false);
            }
        }
        if (isset($data['order_notes'])) {
            $settings['order_notes_required'] = $data['order_notes'] === 'required';
        }

        Audit::withReason($data['reason'], fn () => $company->update([
            'status' => $data['status'],
            'max_users' => $data['max_users'],
            'require_two_factor' => $request->boolean('require_two_factor'),
            'settings' => $settings,
        ]));

        return to_route('ops.clients.show', [$company, 'tab' => 'settings'])->with('status', 'Settings saved.');
    }

    private function validateProfile(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2', Rule::exists('countries', 'code')],
            'tax_id' => ['nullable', 'string', 'max:60'],
        ]);
    }
}
