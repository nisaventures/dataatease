@php
    $notifications = [
        'notify_search_completed' => ['Search completed', 'Notify the client by email each time a search is completed.'],
        'notify_order_completed' => ['Order completed', 'Notify the client by email when the complete Employment Screening report is available.'],
        'notify_report_reopened' => ['Report reopened', 'Notify the client by email when Data At Ease reopens a completed search or order.'],
    ];
@endphp
<form method="POST" action="{{ route('ops.clients.settings.update', $company) }}" class="stack">
    @csrf @method('PUT')
    <fieldset class="stack" @cannot('clients.manage') disabled @endcannot>
    <div class="grid grid-2">
        <section class="card">
            <div class="card-header"><h3>Account</h3></div>
            <div class="card-body">
                <x-field name="status" label="Status" type="select" required hint="Suspended and closed clients cannot sign in to the portal.">
                    @foreach (['active' => 'Active', 'suspended' => 'Suspended', 'closed' => 'Closed'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $company->status) === $value)>{{ $label }}</option>
                    @endforeach
                </x-field>
                <x-field name="max_users" label="Maximum Active Users" type="number" min="1" max="500" :value="$company->max_users" required />
                <x-field name="order_notes" label="Notes for Data At Ease on New Orders" type="select" required hint="Choose Required to make the client write a note for Data At Ease with every new order.">
                    <option value="optional" @selected(old('order_notes', ($company->settings['order_notes_required'] ?? false) ? 'required' : 'optional') === 'optional')>Optional</option>
                    <option value="required" @selected(old('order_notes', ($company->settings['order_notes_required'] ?? false) ? 'required' : 'optional') === 'required')>Required</option>
                </x-field>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Security</h3></div>
            <div class="card-body">
                <div class="setting-row">
                    <div class="setting-text"><strong>Require two-step login</strong>Every user of this client must use an authenticator app to sign in.</div>
                    <input type="hidden" name="require_two_factor" value="0">
                    <label class="check"><input type="checkbox" name="require_two_factor" value="1" @checked(old('require_two_factor', $company->require_two_factor))><span class="sr-only">Require two-step login</span></label>
                </div>
            </div>
        </section>
    </div>
    <section class="card">
        <div class="card-header"><h3>Email Notifications</h3></div>
        <div class="card-body">
            @foreach ($notifications as $key => [$label, $text])
                <div class="setting-row">
                    <div class="setting-text"><strong>{{ $label }}</strong>{{ $text }}</div>
                    <input type="hidden" name="notify[{{ $key }}]" value="0">
                    <label class="check"><input type="checkbox" name="notify[{{ $key }}]" value="1" @checked($company->setting($key))><span class="sr-only">{{ $label }}</span></label>
                </div>
            @endforeach
        </div>
    </section>
    @can('clients.manage')
        <section class="card">
            <div class="card-body">
                <x-field name="reason" label="Reason for the Change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." />
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save Settings</button></div>
        </section>
    @endcan
    </fieldset>
</form>
