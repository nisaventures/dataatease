@php
    $applicant = $order->applicant;
    $tabs = ['searches' => 'Searches', 'applicant' => 'Applicant', 'documents' => 'Documents & Report', 'email' => 'Email Candidate', 'notes' => \App\Support\Features::clientMessages() || $order->messages->isNotEmpty() ? 'Notes & Messages' : 'Notes', 'history' => 'History'];
    $unread = $order->messages->where('author_type', 'client_user')->whereNull('read_by_staff_at')->count();
    $reports = app(\App\Services\Reports::class);
@endphp
<x-layouts.ops :title="$applicant->fullName()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work Queues</a> <span>/</span> <span>{{ $order->reference }}</span></div>
            <h1>{{ $applicant->fullName() }}</h1>
            <p class="row">
                <x-status-badge :status="$order->status" />
                @if ($order->businessDays() !== null)<x-days-badge :order="$order" />@endif
                <span>{{ $order->reference }} · <a href="{{ route('ops.clients.show', $order->company) }}">{{ $order->company->name }}</a>@if ($order->client_reference) · Client Reference: {{ $order->client_reference }}@endif @if ($order->bundle_id && $order->bundle) · Package: {{ $order->bundle->name }}@endif</span>
            </p>
        </div>
        <div class="page-actions">
            @if ($order->status === 'requested')
                @can('cases.manage')<form method="POST" action="{{ route('ops.cases.ongoing', $order) }}">@csrf<button type="submit" class="btn btn-primary"><x-icon name="check" /> Move to Ongoing</button></form>@endcan
            @endif
            @if ($order->status === 'invited')
                @can('applicants.edit')<a href="{{ route('ops.cases.form.form', ['order' => $order->uuid]) }}" class="btn"><x-icon name="pencil" /> Complete Form (Emergency)</a>@endcan
            @endif
            @if ($order->status === 'ongoing' && $order->searches->isNotEmpty() && $order->searches->every(fn ($s) => $s->isCompleted()))
                @can('cases.reopen')<form method="POST" action="{{ route('ops.cases.complete', $order) }}">@csrf<button type="submit" class="btn btn-primary"><x-icon name="check" /> Mark Report As Complete</button></form>@endcan
            @endif
            @if ($order->status === 'completed')
                <a href="{{ route('ops.cases.report', $order) }}" class="btn btn-primary"><x-icon name="download" /> Full Report</a>
                @can('results.edit')<a href="{{ route('ops.cases.report.edit', $order) }}" class="btn"><x-icon name="pencil" /> Edit Report</a>@endcan
                @can('cases.reopen')<button type="button" class="btn" data-modal-open="reopen-case"><x-icon name="refresh" /> Reopen Case</button>@endcan
            @endif
        </div>
    </div>

    @if ($duplicates->isNotEmpty())
        <div class="alert alert-warning dup-warning"><x-icon name="alert" /><span>Possibly screened recently: @foreach ($duplicates as $dup)<a href="{{ route('ops.cases.show', $dup->order) }}">{{ $dup->order->reference }}</a> ({{ $dup->company->name }}, {{ $dup->created_at->appDate() }}){{ $loop->last ? '' : '; ' }}@endforeach</span></div>
    @endif
    @if ($order->instructions)
        <div class="alert alert-info"><x-icon name="info" /><span><strong>Client instructions:</strong> {{ $order->instructions }}</span></div>
    @endif

    <div class="grid grid-3 mb-2">
        <section class="card span-2">
            <div class="card-body">
                <dl class="kv">
                    <dt>Submitted</dt><dd>{{ $order->submitted_at?->appDateTime() ?? 'Waiting for the form' }} @if ($order->fill_mode !== 'applicant')<span class="badge badge-info no-dot">{{ $order->fill_mode === 'client' ? 'Completed by the client on the applicant\'s behalf' : 'Completed by Data At Ease' }}</span>@endif</dd>
                    <dt>Ongoing Since</dt><dd>{{ $order->ongoing_at?->appDateTime() ?? '—' }}</dd>
                    <dt>Completed</dt><dd>{{ $order->completed_at?->appDateTime() ?? '—' }}@if ($order->reopen_count) · Reopened {{ $order->reopen_count }}× @endif</dd>
                    <dt>Target</dt><dd>{{ $order->targetDays() ? $order->targetDays().' business days' : 'No target set on this report' }}</dd>
                </dl>
            </div>
        </section>
        <section class="card">
            <div class="card-body">
                <form method="POST" action="{{ route('ops.cases.assign', $order) }}" class="stack">
                    @csrf @method('PUT')
                    <x-field name="assignee" label="Case Assigned To" type="select" id="case-assignee">
                        <option value="">Unassigned</option>
                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected($order->assigned_to === $s->id)>{{ $s->name }}</option>@endforeach
                    </x-field>
                    @can('cases.manage')<button type="submit" class="btn btn-sm">Save Assignment</button>@endcan
                </form>
            </div>
        </section>
    </div>

    <nav class="tabs" aria-label="Case">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('ops.cases.show', [$order, 'tab' => $key]) }}" class="tab" @if ($tab === $key) aria-current="page" @endif>{{ $label }}@if ($key === 'notes' && $unread)<span class="badge badge-accent no-dot">{{ $unread }}</span>@endif</a>
        @endforeach
    </nav>

    @include('ops.cases.tabs.'.$tab)

    <dialog class="modal" id="reopen-case" aria-labelledby="reopen-case-title">
        <form method="POST" action="{{ route('ops.cases.reopen', $order) }}">
            @csrf
            <div class="modal-header"><h3 id="reopen-case-title">Reopen the Case?</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <p class="small mt-0">The case returns to Ongoing so you can add, remove or manage its searches. Completed searches stay completed; to rework one, reopen that search. The full report is unavailable until the case is completed again. The reason appears in the client’s order history; the client is emailed only if their Report Reopened email is switched on.</p>
                <x-field name="reason" label="Reason" type="textarea" rows="2" id="reopen-case-reason" required />
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Reopen Case</button></div>
        </form>
    </dialog>
</x-layouts.ops>
