<x-layouts.ops title="System settings">
    <div class="page-header">
        <div>
            <h1>System settings</h1>
            <p>Settings that apply to the whole platform: Operations Console, Client Portal and applicant forms.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('ops.settings.update') }}" class="stack">
        @csrf @method('PUT')
        <section class="card">
            <div class="card-header"><h3>Date format</h3></div>
            <div class="card-body stack">
                <p class="small muted mt-0">How dates are shown and typed everywhere, including the applicant form. Dates are stored in a standard way, so changing this never changes any data.</p>
                @foreach (\App\Support\DateFormat::OPTIONS as $value => $option)
                    <label class="choice">
                        <input type="radio" name="date_format" value="{{ $value }}" @checked(old('date_format', $dateFormat) === $value)>
                        <span class="w-full">
                            <span class="format-option"><strong>{{ $option['label'] }}</strong><span class="format-example">{{ $example->format($value) }}</span></span>
                            <span class="small muted">{{ $option['description'] }} · Months as {{ $option['month_label'] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Notifications</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="reminder_days" label="Applicant reminders (days after the invitation)" :value="$reminderDays" placeholder="2, 5, 9" hint="Comma-separated. Leave empty to switch reminders off. Reminders use the same secure link and stop when the form is submitted or the link expires." />
                    <x-field name="ops_mailbox" label="Operations mailbox (optional)" type="email" :value="$opsMailbox" hint="Also receives “new case” and “client message” emails. For example: operations@yourdomain.com." />
                </div>
                <div class="setting-row">
                    <div class="setting-text"><strong>Client messages</strong>Lets clients and Data At Ease write to each other on an order in the Client Portal. When off, the messages box is hidden on both sides.</div>
                    <label class="check"><input type="hidden" name="client_messages" value="0"><input type="checkbox" name="client_messages" value="1" @checked(old('client_messages', $clientMessages))> On</label>
                </div>
                <div class="setting-row">
                    <div class="setting-text"><strong>Scheduler (cron job)</strong>Needed for reminders and the morning summary.</div>
                    @if ($schedulerLastRun && $schedulerLastRun->gt(now()->subMinutes(10)))
                        <span class="badge badge-completed">Running · Last {{ $schedulerLastRun->diffForHumans() }}</span>
                    @else
                        <span class="badge badge-requested">Not running{{ $schedulerLastRun ? ' · Last '.$schedulerLastRun->diffForHumans() : '' }}</span>
                    @endif
                </div>
                @unless ($schedulerLastRun && $schedulerLastRun->gt(now()->subMinutes(10)))
                    <div class="alert alert-warning mb-0"><x-icon name="alert" /><span>In cPanel → Cron Jobs, add a job that runs <strong>every minute</strong>:<br><code>/usr/local/bin/php {{ base_path('artisan') }} schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code></span></div>
                @endunless
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Time zone</h3></div>
            <div class="card-body small">
                <p class="mt-0 mb-0">All times are Atlanta time: <strong>{{ config('app.timezone') }}</strong> (now {{ now()->format('g:i A T') }}). This is fixed for the platform.</p>
            </div>
        </section>
        <section class="card">
            <div class="card-body"><x-field name="reason" label="Reason for the change" type="textarea" rows="2" required hint="Required. Recorded in the audit history." /></div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save settings</button></div>
        </section>
    </form>
</x-layouts.ops>
