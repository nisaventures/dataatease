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
                            <span class="small muted">{{ $option['description'] }} · months as {{ $option['month_label'] }}</span>
                        </span>
                    </label>
                @endforeach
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
