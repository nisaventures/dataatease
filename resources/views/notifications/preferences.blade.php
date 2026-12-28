<x-dynamic-component :component="'layouts.'.$area" title="My Notifications">
    <div class="page-header">
        <div>
            <h1>My Notifications</h1>
            <p>Choose how you hear about each event: by email, in the notification bell, or both.</p>
        </div>
    </div>
    <form method="POST" action="{{ route($area.'.notifications.preferences.save') }}" class="stack">
        @csrf @method('PUT')
        <div class="table-wrap">
            <div class="table-scroll">
                <table class="table prefs-table">
                    <thead><tr><th>Event</th><th>Which {{ $area === 'ops' ? 'cases' : 'orders' }}</th><th class="text-center">Email</th><th class="text-center">In the App</th></tr></thead>
                    <tbody>
                    @foreach ($events as $key => $event)
                        @continue(isset($event['permission']) && ! $user->can($event['permission']))
                        @continue(in_array($key, ['message_to_client', 'message_to_staff'], true) && ! \App\Support\Features::clientMessages())
                        @php
                            $switch = $event['company'] ?? null;
                            $offForCompany = $company && $switch && ! $company->setting($switch);
                            $scopeChoice = ! isset($event['scope']) && ! in_array($key, ['message_to_client', 'invoice_issued', 'invoice_overdue'], true);
                            $defaultScope = $area === 'ops' ? $user->defaultNotificationScope($key) : 'mine';
                        @endphp
                        <tr>
                            <td class="cell-primary">{{ $event['label'] }}<span class="cell-sub">{{ $event['description'] }}@if ($offForCompany) <strong>Switched off for your company{{ $switch === 'notify_report_reopened' ? ' by Data At Ease' : ' (Company profile)' }}.</strong>@endif</span></td>
                            <td class="prefs-scope">
                                @if ($scopeChoice)
                                    <label class="sr-only" for="scope-{{ $key }}">Which for {{ $event['label'] }}</label>
                                    <select id="scope-{{ $key }}" name="prefs[{{ $key }}][scope]" class="select select-sm scope-select">
                                        <option value="mine" @selected($user->notificationSetting($key, 'scope', $defaultScope) === 'mine')>{{ $area === 'ops' ? 'Assigned to me' : 'Orders I placed' }}</option>
                                        <option value="all" @selected($user->notificationSetting($key, 'scope', $defaultScope) === 'all')>{{ $area === 'ops' ? 'All cases' : 'All our orders' }}</option>
                                    </select>
                                @else
                                    <span class="small muted scope-text">{{ $event['scope'] ?? 'All orders' }}</span>
                                @endif
                            </td>
                            <td class="text-center" data-label="Email"><label class="check"><input type="hidden" name="prefs[{{ $key }}][email]" value="0"><input type="checkbox" name="prefs[{{ $key }}][email]" value="1" @checked($user->wantsNotification($key, 'email'))><span class="sr-only">Email for {{ $event['label'] }}</span></label></td>
                            <td class="text-center" data-label="In the App"><label class="check"><input type="hidden" name="prefs[{{ $key }}][in_app]" value="0"><input type="checkbox" name="prefs[{{ $key }}][in_app]" value="1" @checked($user->wantsNotification($key, 'in_app'))><span class="sr-only">In the app for {{ $event['label'] }}</span></label></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <p class="small muted mt-0">Emails never contain personal details, results, or attachments. They only link to the secure {{ $area === 'ops' ? 'Operations Console' : 'Client Portal' }}.</p>
        <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button></div>
    </form>
</x-dynamic-component>
