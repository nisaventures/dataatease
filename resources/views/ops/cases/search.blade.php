@php
    $reports = app(\App\Services\Reports::class);
    $upload = $search->uploads->first();
    $isVerification = $search->product->per_entry || $search->product->category === 'verification';
@endphp
<x-layouts.ops :title="$search->product->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work Queues</a> <span>/</span> <a href="{{ route('ops.cases.show', $order) }}">{{ $order->applicant->fullName() }} · {{ $order->reference }}</a> <span>/</span> <span>{{ $search->product->name }}</span></div>
            <h1>{{ $search->product->name }}</h1>
            <p class="row"><x-status-badge :status="$search->status" /> <x-days-badge :order="$order" /> <span>{{ $order->company->name }}</span>
                @if ($search->isCompleted() && ($outcome = $reports->outcome($search))['flag'])<span class="flag"><x-icon name="flag" class="icon" /> {{ $outcome['label'] }}</span>@elseif (! $search->product->foundIsGood() && $search->record_found)<span class="flag"><x-icon name="flag" class="icon" /> Record Found</span>@endif</p>
        </div>
        <div class="page-actions">
            @if ($search->product->source_url)<a href="{{ $search->product->source_url }}" class="btn" target="_blank" rel="noopener noreferrer"><x-icon name="external" /> Official Source</a>@endif
            @if ($search->isCompleted())
                <a href="{{ route('ops.cases.search.report', [$order, $search->id]) }}" class="btn btn-primary"><x-icon name="download" /> Automatic PDF</a>
                @if ($upload)<a href="{{ route('ops.cases.search.report', [$order, $search->id, 'version' => 'uploaded']) }}" class="btn"><x-icon name="download" /> Uploaded PDF</a>@endif
                @can('cases.reopen')<button type="button" class="btn" data-modal-open="reopen-search"><x-icon name="refresh" /> Reopen</button>@endcan
            @endif
        </div>
    </div>

    @if ($order->status === 'invited')
        <div class="alert alert-info"><x-icon name="info" /><span>The applicant has not submitted the form yet. Findings can be entered once it is submitted.</span></div>
    @elseif ($order->status === 'requested')
        <div class="alert alert-info"><x-icon name="info" /><span>This case is still Requested. Saving findings starts this search; use “Move to Ongoing” on the case to start them all.</span></div>
    @endif

    <div class="grid grid-3">
        <div class="span-2">
            @if ($search->entrySection())
                @php $schema = new \App\Services\Application\SectionSchema($search->entrySection()); @endphp
                @forelse ($entries as $entry)
                    @php $result = $results->get($entry->id); @endphp
                    <section class="result-card {{ $result?->isFinal() ? 'is-final' : '' }}" id="entry-{{ $entry->id }}">
                        <header>
                            <div><strong>{{ $schema->summary($entry->data) }}</strong>@if ($period = $schema->period($entry->data))<div class="small muted">{{ $period }}</div>@endif</div>
                            <span class="badge {{ $result?->isFinal() ? 'badge-completed' : ($result ? 'badge-ongoing' : '') }}">{{ $result?->isFinal() ? 'Final' : ($result ? 'Draft' : 'Not started') }}</span>
                        </header>
                        <div class="body">
                            <details class="mb-2"><summary class="small">What the Applicant Entered</summary>
                                <dl class="kv mt-1">
                                    @foreach ($schema->fields() as $key => $field)
                                        @continue(! isset($entry->data[$key]) || $entry->data[$key] === '')
                                        <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}</dd>
                                    @endforeach
                                </dl>
                            </details>
                            @include('ops.cases._result-form', ['entry' => $entry])
                        </div>
                    </section>
                @empty
                    <div class="alert alert-warning"><x-icon name="alert" /><span>The applicant has no {{ strtolower($schema->label()) }} entries. Add them on the case's Applicant tab first.</span></div>
                @endforelse
            @else
                <section class="result-card {{ $results->get(0)?->isFinal() ? 'is-final' : '' }}">
                    <header><strong>Findings</strong><span class="badge {{ $results->get(0)?->isFinal() ? 'badge-completed' : ($results->get(0) ? 'badge-ongoing' : '') }}">{{ $results->get(0)?->isFinal() ? 'Final' : ($results->get(0) ? 'Draft' : 'Not started') }}</span></header>
                    <div class="body">
                        <details class="mb-2"><summary class="small">Applicant Details for This Search</summary>
                            <dl class="kv mt-1">
                                <dt>Name</dt><dd>{{ $order->applicant->fullName() }}@if ($order->applicant->other_names) (also {{ $order->applicant->other_names }})@endif</dd>
                                <dt>Date of Birth</dt><dd>{{ $order->applicant->date_of_birth ? \App\Support\DateFormat::display($order->applicant->date_of_birth) : '—' }}</dd>
                                @foreach ($entriesBySection->get('address', collect()) as $a)<dt>Address</dt><dd>{{ $a->data['line1'] ?? '' }}, {{ $a->data['city'] ?? '' }} {{ $a->data['state'] ?? '' }} {{ $a->data['postal_code'] ?? '' }}</dd>@endforeach
                            </dl>
                        </details>
                        @include('ops.cases._result-form', ['entry' => null])
                    </div>
                </section>
            @endif
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-header"><h3>Assignment</h3></div>
                <form method="POST" action="{{ route('ops.cases.search.assign', [$order, $search->id]) }}" class="card-body">
                    @csrf @method('PUT')
                    <x-field name="assignee" label="Search Assigned To" type="select" id="search-assignee">
                        <option value="">Unassigned</option>
                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected($search->assigned_to === $s->id)>{{ $s->name }}</option>@endforeach
                    </x-field>
                    @can('cases.manage')<button type="submit" class="btn btn-sm">Save</button>@endcan
                </form>
            </section>

            <section class="card">
                <div class="card-header"><h3>Activity Log</h3><span class="xsmall muted">Super Admin only</span></div>
                <div class="card-body">
                    <ul class="attribution">
                        @php $times = \App\Support\Text::occurrences($search->activity, fn ($a) => $a->action); @endphp
                        @forelse ($search->activity as $a)
                            <li><span><strong>{{ $a->label() }}{{ \App\Support\Text::times($times[$a->id]) }}</strong>@if ($a->note)<span class="xsmall muted"> · {{ $a->note }}</span>@endif</span><span class="xsmall muted nowrap">{{ $a->staff?->name ?? ($a->action === 'added' ? 'Client' : 'System') }} · {{ $a->created_at->appDateTime() }}</span></li>
                        @empty
                            <li class="muted">Nothing yet.</li>
                        @endforelse
                    </ul>
                </div>
            </section>

            @if ($isVerification)
                <section class="card" id="attempts">
                    <div class="card-header"><h3>Contact Attempts</h3></div>
                    <div class="card-body">
                        <ul class="attribution">
                            @forelse ($search->attempts as $att)
                                <li><span><strong>{{ \App\Models\SearchAttempt::OUTCOMES[$att->outcome] ?? $att->outcome }}</strong> · {{ \App\Models\SearchAttempt::METHODS[$att->method] ?? $att->method }}@if ($att->contact) · {{ $att->contact }}@endif @if ($att->note)<br><span class="xsmall muted">{{ $att->note }}</span>@endif</span><span class="xsmall muted nowrap">{{ $att->staff?->name }} · {{ $att->attempted_at->appDateTime() }}</span></li>
                            @empty
                                <li class="muted">No attempts logged.</li>
                            @endforelse
                        </ul>
                        @can('cases.manage')
                            <form method="POST" action="{{ route('ops.cases.search.attempt', [$order, $search->id]) }}" class="mt-2">
                                @csrf
                                @if ($entries->isNotEmpty())
                                    <x-field name="applicant_entry_id" label="For" type="select" id="att-entry">
                                        @foreach ($entries as $e)<option value="{{ $e->id }}">{{ (new \App\Services\Application\SectionSchema($e->section_key))->summary($e->data) }}</option>@endforeach
                                    </x-field>
                                @endif
                                <div class="grid grid-2">
                                    <x-field name="method" label="Method" type="select" id="att-method">@foreach (\App\Models\SearchAttempt::METHODS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</x-field>
                                    <x-field name="outcome" label="Outcome" type="select" id="att-outcome">@foreach (\App\Models\SearchAttempt::OUTCOMES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</x-field>
                                </div>
                                <x-field name="contact" label="Contact (Name, Number or Address)" id="att-contact" />
                                <x-field name="note" label="Note" type="textarea" rows="2" id="att-note" />
                                <button type="submit" class="btn btn-sm">Log Attempt</button>
                            </form>
                        @endcan
                    </div>
                </section>
            @endif

            {{-- Billing (round 25): quantity and base price, the third-party fee underneath, and the total, in one card. --}}
            @php $billTotal = \App\Support\Money::decimal(\App\Support\Money::times($search->quantity, $search->unit_price) + \App\Support\Money::cents($search->third_party_fee)); @endphp
            <section class="card" id="billing">
                <div class="card-header"><h3>Billing</h3><span class="badge no-dot">{{ \App\Services\Billing::STATUS_LABELS[$search->billing_status] ?? $search->billing_status }}</span></div>
                <div class="card-body small stack">
                    @if ($search->in_package)<p class="mt-0 mb-0">Billed through the package's fixed price on this order.</p>@endif
                    @php $billLocked = in_array($search->billing_status, ['draft', ...\App\Services\Billing::BILLED], true);
                        $feeDiff = in_array($search->billing_status, \App\Services\Billing::BILLED, true) ? app(\App\Services\Billing::class)->feeDifference($search) : 0; @endphp
                    @if ($feeDiff > 0)
                        <div class="alert alert-warning mb-0"><x-icon name="alert" /><span>{{ \App\Support\Money::format(\App\Support\Money::decimal($feeDiff)) }} of the third-party fee is not billed yet. @can('billing.view')<a href="{{ route('ops.billing.review') }}">Review Changes After Invoice</a>@endcan</span></div>
                    @elseif ($feeDiff < 0)
                        <div class="alert alert-warning mb-0"><x-icon name="alert" /><span>The third-party fee is {{ \App\Support\Money::format(\App\Support\Money::decimal(-$feeDiff)) }} lower than billed. Use a credit memo on the original invoice.</span></div>
                    @endif
                    <form method="POST" action="{{ route('ops.cases.search.fee', [$order, $search->id]) }}" class="stack" novalidate>
                        @csrf @method('PUT')
                        @can('pricing.manage')
                            <fieldset class="stack" @disabled($billLocked)>
                                <div class="grid grid-2">
                                    <x-field name="quantity" label="Quantity" type="number" min="1" max="999" :value="$search->quantity" id="bill-qty" hint="For example, the number of counties searched." />
                                    <x-field name="unit_price" label="Base Price ({{ config('screening.currency') }})" type="number" step="0.01" min="0" :value="$search->unit_price" id="bill-price" hint="Set when the order was placed." />
                                </div>
                                <label class="check"><input type="hidden" name="no_charge" value="0"><input type="checkbox" name="no_charge" value="1" @checked(old('no_charge', $search->billing_status === 'no_charge' ? '1' : '0') === '1')> No charge for this search</label>
                                <x-field name="reason" label="Reason for Price Change" id="bill-reason" hint="Needed only when you change the quantity, base price or no charge." />
                            </fieldset>
                            @if ($billLocked)<p class="muted mb-0">Already on an invoice: change the quantity or price on the invoice (Edit Invoice), or use a credit memo. A third-party fee saved below is billed as a difference.</p>@endif
                        @else
                            <p class="mb-0">Quantity and base price: {{ $search->quantity }} × {{ \App\Support\Money::format($search->unit_price) }}</p>
                        @endcan
                        <div class="billing-fee stack">
                            <h4 class="billing-sub">Third-Party Fee</h4>
                            <div class="grid grid-2">
                                <x-field name="third_party_fee" label="Amount ({{ config('screening.currency') }})" type="number" step="0.01" min="0" :value="$search->third_party_fee" id="fee-amount" hint="Court or agency fee passed through to the client's invoice." />
                                <x-field name="third_party_note" label="Description" :value="$search->third_party_note" id="fee-note" />
                            </div>
                        </div>
                        @can('cases.manage')<div><button type="submit" class="btn btn-primary btn-sm"><x-icon name="check" /> Save Billing</button></div>@endcan
                    </form>
                    <p class="billing-total mb-0"><span>Total</span><strong>{{ \App\Support\Money::format($billTotal) }}</strong></p>
                    <p class="xsmall muted mt-0 mb-0">Quantity × base price + third-party fee.</p>
                </div>
            </section>

            @can('reports.upload')
                <section class="card">
                    <div class="card-header"><h3>Report PDF Upload</h3></div>
                    <div class="card-body stack small">
                        @if (! $search->isCompleted())
                            <p class="muted mb-0">Available once the search is completed. Clients get the automatic PDF unless one is uploaded here.</p>
                        @else
                            <p class="mt-0 mb-0">Client downloads: <strong>{{ $upload ? 'Uploaded PDF' : 'Automatic PDF' }}</strong></p>
                            <form method="POST" action="{{ route('ops.cases.search.upload', [$order, $search->id]) }}" enctype="multipart/form-data">
                                @csrf
                                <x-field name="file" label="{{ $upload ? 'Replace uploaded PDF' : 'Upload a PDF instead' }}" type="file" accept="application/pdf" id="search-upload" required />
                                <button type="submit" class="btn btn-sm"><x-icon name="upload" /> Upload</button>
                            </form>
                            @if ($upload)
                                <form method="POST" action="{{ route('ops.cases.search.upload.remove', [$order, $search->id]) }}" data-confirm="Remove the uploaded PDF? The client gets the automatic PDF again.">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost"><x-icon name="trash" /> Remove Upload</button></form>
                            @endif
                        @endif
                    </div>
                </section>
            @endcan
        </div>
    </div>

    <dialog class="modal" id="reopen-search" aria-labelledby="reopen-search-title">
        <form method="POST" action="{{ route('ops.cases.search.reopen', [$order, $search->id]) }}">
            @csrf
            <div class="modal-header"><h3 id="reopen-search-title">Reopen {{ $search->product->name }}?</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <p class="small mt-0">The search returns to Ongoing{{ $order->status === 'completed' ? ', and so does the case' : '' }}. Its report is unavailable until it is completed again. The reason appears in the client’s order history.</p>
                <x-field name="reason" label="Reason" type="textarea" rows="2" id="reopen-search-reason" required />
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Reopen Search</button></div>
        </form>
    </dialog>
</x-layouts.ops>
