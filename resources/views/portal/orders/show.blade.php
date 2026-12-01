@php
    $applicant = $order->applicant;
    $invitation = $order->invitations->first();
    $order->load('consents');
@endphp
<x-layouts.portal :title="$applicant->fullName()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>{{ $order->reference }}</span></div>
            <h1>{{ $applicant->fullName() }}</h1>
            <p><x-status-badge :status="$order->status" /> · {{ $order->reference }}@if ($order->client_reference) · your ref. {{ $order->client_reference }}@endif · ordered {{ $order->created_at->format('M j, Y') }}</p>
        </div>
        @if ($order->isAwaitingForm())
            @can('orders.create')
                <div class="page-actions">
                    <form method="POST" action="{{ route('portal.orders.invitation', $order) }}">@csrf<button type="submit" class="btn"><x-icon name="mail" /> {{ $invitation ? 'Resend invitation' : 'Send invitation' }}</button></form>
                    <a href="{{ route('portal.orders.form.form', ['order' => $order->uuid]) }}" class="btn btn-primary"><x-icon name="pencil" /> Fill in on behalf</a>
                </div>
            @endcan
        @endif
    </div>

    <div class="grid grid-3">
        <div class="stack span-2">
            @if ($order->isAwaitingForm())
                <div class="alert alert-info"><x-icon name="info" /><span>
                    Waiting for the applicant's form.
                    @if ($invitation) Link sent to {{ $invitation->sent_to }} on {{ $invitation->created_at->format('M j, Y') }}{{ $invitation->opened_at ? ', opened '.$invitation->opened_at->format('M j, Y') : ', not opened yet' }}; it works until {{ $invitation->expires_at->format('M j, Y') }}. @endif
                </span></div>
            @endif

            <section class="card">
                <div class="card-header"><h3>Searches</h3></div>
                <ul class="page-list">
                    @foreach ($order->searches as $search)
                        <li><span class="w-full"><strong>{{ $search->product->name }}</strong></span><x-status-badge :status="$search->status" /></li>
                    @endforeach
                </ul>
            </section>

            @if (! $order->isAwaitingForm())
                <section class="card">
                    <div class="card-header"><h3>Applicant information</h3><span class="small muted">Submitted {{ $order->submitted_at?->format('M j, Y g:i A') }}</span></div>
                    <div class="card-body">
                        <dl class="summary">
                            <dt>Name</dt><dd>{{ $applicant->fullName() }}</dd>
                            @if ($applicant->other_names)<dt>Other names</dt><dd>{{ $applicant->other_names }}</dd>@endif
                            <dt>Date of birth</dt><dd>{{ $applicant->date_of_birth ? \Carbon\Carbon::parse($applicant->date_of_birth)->format('M j, Y') : '—' }}</dd>
                            <dt>Email</dt><dd>{{ $applicant->email }}</dd>
                            <dt>Phone</dt><dd>{{ $applicant->phone ?: '—' }}</dd>
                            <dt>SSN / ID</dt><dd>{{ $applicant->maskedNationalId() ?? '—' }}</dd>
                        </dl>
                        @foreach ($entriesBySection as $section => $entries)
                            @php $schema = new \App\Services\Application\SectionSchema($section); @endphp
                            <h4 class="mt-3">{{ $schema->label() }}</h4>
                            @foreach ($entries as $entry)
                                <dl class="summary {{ $loop->first ? '' : 'mt-2' }}">
                                    @foreach ($schema->fields() as $key => $field)
                                        @continue(! isset($entry->data[$key]) || $entry->data[$key] === '')
                                        <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}</dd>
                                    @endforeach
                                </dl>
                            @endforeach
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-header"><h3>Consents</h3></div>
                <div class="card-body small">
                    @forelse ($consents as $consent)
                        <p class="mt-0">{{ $consent->version?->document?->title }} (v{{ $consent->version?->version }})<br>
                            <span class="muted">{{ $consent->typed_name ? 'Signed “'.$consent->typed_name.'”' : 'Accepted' }} {{ $consent->signed_at->format('M j, Y g:i A') }}{{ $consent->on_behalf_by_id ? ' · on behalf' : '' }}</span></p>
                    @empty
                        <p class="muted mb-0">None yet.</p>
                    @endforelse
                </div>
            </section>
            <section class="card">
                <div class="card-header"><h3>Documents</h3></div>
                <div class="card-body small">
                    @forelse ($order->documents as $doc)
                        <p class="mt-0"><a href="{{ route('portal.orders.document', [$order, $doc->uuid]) }}"><x-icon name="download" class="icon" /> {{ $doc->original_name }}</a><br><span class="muted">{{ $doc->categoryLabel() }} · {{ $doc->readableSize() }}</span></p>
                    @empty
                        <p class="muted mb-0">None.</p>
                    @endforelse
                </div>
            </section>
            <section class="card">
                <div class="card-header"><h3>History</h3></div>
                <div class="card-body">
                    <ul class="timeline small">
                        @foreach ($order->statusHistory as $h)
                            <li><strong>{{ ucfirst($h->to) }}</strong>@if ($h->reason) · {{ $h->reason }}@endif<div class="muted xsmall">{{ $h->created_at->format('M j, Y g:i A') }}</div></li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>
    </div>
</x-layouts.portal>
