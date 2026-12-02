<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\NotificationTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Email wording per event, for everyone or for one client, with placeholders (OP-24). */
class TemplateController extends Controller
{
    public const PLACEHOLDERS = [
        '{applicant}' => 'Applicant name', '{reference}' => 'Order reference', '{client}' => 'Client name',
        '{client_reference}' => "Client's own reference", '{search}' => 'Search name (search events)',
        '{expires}' => 'Link expiry date (reminders)', '{count}' => 'Number of cases (summary)', '{list}' => 'List of cases (summary)',
    ];

    private function event(string $event): array
    {
        return config("notifications.events.{$event}") ?? abort(404);
    }

    public function index(): View
    {
        return view('ops.templates.index', [
            'events' => config('notifications.events'),
            'overrides' => NotificationTemplate::with('company')->get()->groupBy('event'),
        ]);
    }

    public function edit(Request $request, string $event): View
    {
        $definition = $this->event($event);
        $company = $request->integer('client') ? Company::findOrFail($request->integer('client')) : null;
        $template = NotificationTemplate::where('event', $event)->where('company_id', $company?->id)->first();

        return view('ops.templates.edit', [
            'key' => $event, 'event' => $definition, 'company' => $company, 'template' => $template,
            'subject' => $template->subject ?? $definition['subject'], 'body' => $template->body ?? $definition['body'],
            'clients' => $definition['audience'] === 'staff' ? collect() : Company::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'sample' => ['{applicant}' => 'Jamie Rivera', '{reference}' => 'DAE-2612-7KX4P', '{client}' => $company?->name ?? 'Sample Client Inc.',
                '{client_reference}' => 'REQ-1001', '{search}' => 'County criminal, 7 years', '{expires}' => now()->addDays(14)->appDate(),
                '{count}' => '2', '{list}' => "• Jamie Rivera – Sample Client Inc. (DAE-2612-7KX4P): 6 business days of 5 – OVERDUE\n• Pat Lee – Sample Client Inc. (DAE-2612-KNQC4): 4 business days of 5"],
        ]);
    }

    public function save(Request $request, string $event): RedirectResponse
    {
        $this->event($event);
        $data = $request->validate([
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        NotificationTemplate::updateOrCreate(['event' => $event, 'company_id' => $data['company_id'] ?? null],
            ['subject' => $data['subject'], 'body' => $data['body'], 'is_active' => true]);

        return to_route('ops.templates.edit', [$event, 'client' => $data['company_id'] ?? null])->with('status', 'Template saved. New emails use this wording.');
    }

    public function reset(Request $request, string $event): RedirectResponse
    {
        $this->event($event);
        $companyId = $request->integer('company_id') ?: null;
        NotificationTemplate::where('event', $event)->where('company_id', $companyId)->get()->each->delete();

        return to_route('ops.templates.edit', [$event, 'client' => $companyId])->with('status', $companyId ? 'Client wording removed; this client gets the standard wording.' : 'Standard wording restored.');
    }
}
