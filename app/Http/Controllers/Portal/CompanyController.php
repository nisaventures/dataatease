<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The client's own company profile and email preferences (within what Data At Ease allows). */
class CompanyController extends Controller
{
    /** Notification settings clients may change themselves. "Report reopened" stays with Data At Ease. */
    public const CLIENT_NOTIFICATIONS = [
        'notify_search_completed' => ['Each search completed', 'Notify us by email each time a search on one of our orders is completed.'],
        'notify_order_completed' => ['Order completed', 'Notify us by email when the complete Employment Screening report is available.'],
    ];

    public function edit(Request $request): View
    {
        $company = $request->user('client')->company;

        return view('portal.company.edit', [
            'company' => $company,
            'countries' => Country::forSelect()->get(),
            'members' => $request->user('client')->can('users.manage') ? $company->users()->with('roles')->orderByDesc('is_active')->orderBy('name')->get() : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $request->user('client')->company;
        $data = $request->validate([
            'legal_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'size:2', Rule::exists('countries', 'code')],
            'notify' => ['array'],
            'notify.*' => ['boolean'],
        ]);

        $settings = $company->settings ?? [];
        foreach (array_keys(self::CLIENT_NOTIFICATIONS) as $key) {
            $settings[$key] = (bool) ($data['notify'][$key] ?? false);
        }
        unset($data['notify']);

        $company->update($data + ['settings' => $settings]);

        return to_route('portal.company.edit')->with('status', 'Company profile saved.');
    }
}
