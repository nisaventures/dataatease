@php
    $reports = app(\App\Services\Reports::class);
    $applicant = $order->applicant;
    $invitation = $order->invitations->first();
    $order->load('consents');
@endphp
<x-layouts.portal :title="$applicant->fullName()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>{{ $order->reference }}</span></div>
            <h1>{{ $applicant->fullName() }}</h1>
            <p><x-status-badge :status="$order->status" /> · {{ $order->reference }}@if ($order->client_reference) · Your Reference: {{ $order->client_reference }}@endif @if ($order->bundle_id && $order->bundle) · Package: {{ $order->bundle->name }}@endif · Ordered {{ $order->created_at->appDate() }}</p>
        </div>
        @if ($order->status === 'completed' && auth('client')->user()->can('reports.download'))
            <div class="page-actions">
                <a href="{{ route('portal.orders.report', $order) }}" class="btn btn-primary"><x-icon name="download" /> Full Report (PDF)</a>
                <a href="{{ route('portal.orders.authorization', $order) }}" class="btn"><x-icon name="file" /> Signed Authorization</a>
            </div>
        @endif
        @if ($reports->progressAvailable($order) && auth('client')->user()->can('reports.download'))
            <div class="page-actions">
                <a href="{{ route('portal.orders.progress-report', $order) }}" class="btn btn-primary"><x-icon name="download" /> Progress Report (PDF)</a>
            </div>
        @endif
        @if ($order->isAwaitingForm())
            @can('orders.create')
                <div class="page-actions">
                    <form method="POST" action="{{ route('portal.orders.invitation', $order) }}">@csrf<button type="submit" class="btn"><x-icon name="mail" /> {{ $invitation ? 'Resend invitation' : 'Send Invitation' }}</button></form>
                    <a href="{{ route('portal.orders.form.form', ['order' => $order->uuid]) }}" class="btn btn-primary"><x-icon name="pencil" /> Complete on Behalf</a>
                    <a href="{{ route('portal.orders.release', $order) }}" class="btn" target="_blank" rel="noopener"><x-icon name="file" /> Print Release Form</a>
                </div>
            @endcan
        @endif
    </div>

    <div class="grid grid-3">
        <div class="stack span-2">
            @if ($releaseOnly ?? false)
                <section class="card card-highlight" id="signed-release">
                    <div class="card-header"><h3>One Step Left: Signed Disclosure and Authorization</h3></div>
                    <div class="card-body stack">
                        <p class="mt-0">The application is complete. Have {{ $applicant->fullName() }} sign the Disclosure and Authorization, then upload the signed copy. The order then moves to Requested.</p>
                        <ol class="steps-list">
                            <li><a href="{{ route('portal.orders.release', $order) }}" target="_blank" rel="noopener">Download the Disclosure and Authorization</a> and print it.</li>
                            <li>The applicant reads it, signs and dates it.</li>
                            <li>Scan or photograph the signed pages and upload them here.</li>
                        </ol>
                    </div>
                    <form method="POST" action="{{ route('portal.orders.signed-release', $order) }}" enctype="multipart/form-data" class="card-footer stack">
                        @csrf
                        <x-field name="file" id="signed-release-file" label="Signed Disclosure and Authorization" type="file" required accept=".pdf,.jpg,.jpeg,.png,.heic,.webp,application/pdf,image/*" hint="A PDF or photo, up to 10 MB." />
                        <label class="check"><input type="checkbox" name="confirm" value="1" required> I confirm that the applicant personally signed this authorization.</label>
                        @error('confirm')<span class="field-error">{{ $message }}</span>@enderror
                        <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Upload and Submit</button></div>
                    </form>
                </section>
            @elseif ($order->isAwaitingForm())
                <div class="alert alert-info"><x-icon name="info" /><span>
                    Waiting for the applicant's form.
                    @if ($invitation) Link sent to {{ $invitation->sent_to }} on {{ $invitation->created_at->appDate() }}{{ $invitation->opened_at ? ', opened '.$invitation->opened_at->appDate() : ', not opened yet' }}; it works until {{ $invitation->expires_at->appDate() }}. @endif
                </span></div>
                @can('orders.edit-requested')
                    <details class="card details-card">
                        <summary><span class="summary-text">Wrong Email Address?<span class="summary-sub">Change it and send a new link</span></span></summary>
                        <form method="POST" action="{{ route('portal.orders.email', $order) }}" class="card-body row">
                            @csrf @method('PUT')
                            <label class="sr-only" for="new-email">Applicant's email</label>
                            <input id="new-email" type="email" name="email" class="input w-auto-grow" value="{{ old('email', $applicant->email) }}" required>
                            <button type="submit" class="btn btn-primary"><x-icon name="mail" /> Save and Send</button>
                            @error('email')<span class="field-error w-full">{{ $message }}</span>@enderror
                        </form>
                    </details>
                @endcan
            @endif

            @if ($missing)
                <div class="alert alert-warning"><x-icon name="alert" /><span>The searches on this order need more information: @foreach ($missing as $section => $label)<a href="{{ route('portal.orders.edit-section', [$order, $section]) }}">{{ $label }}</a>{{ $loop->last ? '' : ', ' }}@endforeach.</span></div>
            @endif
            <section class="card">
                <div class="card-header"><h3>Searches</h3>@if ($canEditSearches)<span class="small muted">You can remove searches until Data At Ease begins processing this order.</span>@endif</div>
                <ul class="page-list">
                    @foreach ($order->searches as $search)
                        @php $outcome = $search->isCompleted() ? $reports->outcome($search) : null; @endphp
                        <li class="search-item">
                            <div class="w-full">
                                <strong>{{ $search->product->name }}</strong>
                                @if ($outcome)
                                    <div class="small outcome-line">
                                        <span class="{{ $outcome['flag'] ? 'flag' : 'muted' }}">@if ($outcome['flag'])<x-icon name="flag" class="icon" />@endif{{ $outcome['label'] }}</span>
                                        <span class="muted" aria-hidden="true">·</span>
                                        <span class="muted">Completed {{ $search->completed_at?->appDate() }}</span>
                                    </div>
                                    <details class="mt-1"><summary class="small">View Findings</summary>
                                        @foreach ($search->results->where('state', 'final') as $result)
                                            <div class="finding-entry">
                                            @if ($title = $reports->entryTitle($result->entry))<h4 class="finding-title">{{ $title }}</h4>@endif
                                            <dl class="summary">
                                                @foreach (($result->labels ?? []) as $key => $label)
                                                    @continue(! array_key_exists($key, $result->data ?? []))
                                                    @php $v = $result->data[$key]; @endphp
                                                    <dt>{{ $search->product->resultFields->firstWhere('key', $key)?->label ?? $label }}</dt><dd class="pre-wrap">{{ \App\Services\Reports::displayValue($v) }}</dd>
                                                @endforeach
                                            </dl>
                                            </div>
                                        @endforeach
                                    </details>
                                @elseif (($draft = $reports->inProgressFindings($search))->isNotEmpty())
                                    <details class="mt-1"><summary class="small">View Findings <span class="muted">(In Progress)</span></summary>
                                        <p class="alert alert-warning small mt-1"><x-icon name="clock" /><span><strong>In Progress, Not Final.</strong> Data At Ease is still working on this search. These findings may change and should not be used for a hiring decision until the search is completed.</span></p>
                                        @foreach ($draft as $result)
                                            <div class="finding-entry">
                                            @if ($title = $reports->entryTitle($result->entry))<h4 class="finding-title">{{ $title }}</h4>@endif
                                            <dl class="summary">
                                                @foreach (($result->labels ?? []) as $key => $label)
                                                    @continue(! array_key_exists($key, $result->data ?? []) || in_array($result->data[$key], [null, '', []], true))
                                                    <dt>{{ $search->product->resultFields->firstWhere('key', $key)?->label ?? $label }}</dt><dd class="pre-wrap">{{ \App\Services\Reports::displayValue($result->data[$key]) }}</dd>
                                                @endforeach
                                            </dl>
                                            </div>
                                        @endforeach
                                    </details>
                                @endif
                            </div>
                            @if ($search->isCompleted() && auth('client')->user()?->can('reports.download'))
                                <a href="{{ route('portal.orders.search.report', [$order, $search->id]) }}" class="btn btn-sm" aria-label="Download the {{ $search->product->name }} report"><x-icon name="download" /> PDF</a>
                            @endif
                            @if ($canEditSearches && $order->searches->count() > 1)
                                <form method="POST" action="{{ route('portal.orders.searches.remove', [$order, $search->id]) }}" class="inline-form" data-confirm="Remove {{ $search->product->name }} from this order?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Remove {{ $search->product->name }}"><x-icon name="trash" /></button>
                                </form>
                            @endif
                            <x-status-badge :status="$search->status" class="search-status" />
                        </li>
                    @endforeach
                </ul>
                @if ($canAddSearches)
                    <details class="details-card add-searches">
                        <summary><span><x-icon name="plus" class="icon" /> Add Searches</span>@if ($order->status === 'ongoing')<span class="small muted">Searches added now can no longer be removed.</span>@endif</summary>
                        <form method="POST" action="{{ route('portal.orders.searches.add', $order) }}" class="card-body">
                            @csrf
                            <div class="picker" data-picker>
                                <div class="picker-toolbar">
                                    <label class="search-box picker-search"><span class="sr-only">Find a Search</span><x-icon name="search" class="icon" /><input type="search" class="input" placeholder="Find a search…" data-picker-filter autocomplete="off"></label>
                                    <span class="picker-count" data-picker-count aria-live="polite">0 selected</span>
                                    <button type="button" class="btn btn-sm btn-ghost" data-picker-clear>Clear</button>
                                </div>
                                <p class="empty-note" data-picker-empty hidden>No searches match.</p>
                                @foreach ($addable as $category => $items)
                                    <details class="picker-group" data-picker-group>
                                        <summary><span>{{ \App\Models\ProductCategory::label($category) }}</span><span class="picker-group-meta"><span data-group-selected></span>{{ $items->count() }}</span></summary>
                                        <div class="option-grid">
                                            @foreach ($items as $product)
                                                <label class="option" data-option="{{ mb_strtolower($product->name.' '.\App\Models\ProductCategory::label($category)) }}"><input type="checkbox" name="products[]" value="{{ $product->id }}"><span class="option-text"><span class="option-title">{{ $product->name }}</span></span></label>
                                            @endforeach
                                        </div>
                                    </details>
                                @endforeach
                            </div>
                            <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add to Order</button></div>
                        </form>
                    </details>
                @endif
            </section>

            @if ($order->status === 'ongoing')
                <div class="alert alert-info"><x-icon name="lock" /><span>Data At Ease is currently processing this order. You can still add searches; however, searches can no longer be removed and the applicant's information can no longer be changed. {{ \App\Support\Features::clientMessages() ? 'Please use the messages to request any changes.' : 'Please contact Data At Ease to request any changes.' }}</span></div>
            @elseif ($order->status === 'completed')
                <div class="alert alert-info"><x-icon name="lock" /><span>This order is completed, so it can no longer be changed. {{ \App\Support\Features::clientMessages() ? 'Please use the messages to request any changes.' : 'Please contact Data At Ease to request any changes.' }}</span></div>
            @endif
            @if (! $order->isAwaitingForm())
                <section class="card">
                    <div class="card-header"><h3>Applicant Information</h3>
                        <span class="row">
                            @if ($order->submitted_at)<span class="small muted">Submitted {{ $order->submitted_at->appDateTime() }}</span>@endif
                            @if ($canEditInfo)<a href="{{ route('portal.orders.edit-section', [$order, 'identity']) }}" class="btn btn-sm"><x-icon name="pencil" /> Edit</a>@endif
                        </span>
                    </div>
                    <div class="card-body">
                        <dl class="summary">
                            <dt>Name</dt><dd>{{ $applicant->fullName() }}</dd>
                            @if ($applicant->other_names)<dt>Other Names</dt><dd>{{ $applicant->other_names }}</dd>@endif
                            <dt>Date of Birth</dt><dd>{{ $applicant->date_of_birth ? \Carbon\Carbon::parse($applicant->date_of_birth)->appDate() : '—' }}</dd>
                            <dt>Email</dt><dd>{{ $applicant->email }}</dd>
                            <dt>Phone</dt><dd>{{ $applicant->phone ?: '—' }}</dd>
                            <dt>SSN</dt><dd>{{ $applicant->maskedNationalId() ?? '—' }}</dd>
                        </dl>
                        @foreach ($entriesBySection as $section => $entries)
                            @php $schema = new \App\Services\Application\SectionSchema($section); @endphp
                            <h4 class="info-section-title row-between">{{ $schema->label() }}@if ($canEditInfo)<a href="{{ route('portal.orders.edit-section', [$order, $section]) }}" class="btn btn-sm">Edit</a>@endif</h4>
                            @foreach ($entries as $entry)
                                <div class="finding-entry">
                                    @if ($schema->isRepeatable() && ($summary = $schema->summary($entry->data)))<h4 class="finding-title">{{ $summary }}</h4>@endif
                                    <dl class="summary">
                                        @foreach ($schema->fields() as $key => $field)
                                            @continue(! isset($entry->data[$key]) || $entry->data[$key] === '')
                                            <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}</dd>
                                        @endforeach
                                    </dl>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <div class="stack">
            @if (\App\Support\Features::clientMessages())
            <section class="card" id="messages">
                <div class="card-header"><h3>Messages</h3><span class="small muted">With Data At Ease</span></div>
                <div class="card-body">
                    <ul class="messages">
                        @forelse ($order->messages as $message)
                            <li class="message {{ $message->isFromStaff() ? 'from-them' : 'from-us' }}">
                                <div class="message-meta"><strong>{{ $message->clientFacingAuthor() }}</strong> · {{ $message->created_at->appDateTime() }}</div>
                                <div class="message-body">{{ $message->body }}</div>
                            </li>
                        @empty
                            <li class="small muted">No messages yet. Questions about this order? Send a message to Data At Ease here instead of using email.</li>
                        @endforelse
                    </ul>
                    <form method="POST" action="{{ route('portal.orders.messages', $order) }}" class="mt-2">
                        @csrf
                        <x-field name="body" label="New Message" type="textarea" rows="3" required />
                        <div class="text-right"><button type="submit" class="btn btn-sm btn-primary"><x-icon name="mail" /> Send</button></div>
                    </form>
                </div>
            </section>
            @endif
            <section class="card" id="documents">
                <div class="card-header"><h3>Documents</h3></div>
                <div class="card-body small">
                    @forelse ($order->documents->filter->visibleToClient() as $doc)
                        <p class="mt-0">@php $dl = route('portal.orders.document', [$order, $doc->uuid]); @endphp<a href="{{ \App\Support\FilePreview::canShow($doc) ? $dl.'?inline=1' : $dl }}" data-preview="{{ \App\Support\FilePreview::kind($doc) }}" data-download="{{ $dl }}" data-name="{{ $doc->original_name }}" data-meta="{{ $doc->categoryLabel() }} · {{ $doc->readableSize() }}"><x-icon name="file" class="icon" /> {{ $doc->original_name }}</a><br><span class="muted">{{ $doc->categoryLabel() }} · {{ $doc->readableSize() }} · {{ $doc->created_at->appDate() }}</span></p>
                    @empty
                        <p class="muted mb-0">None.</p>
                    @endforelse
                </div>
                @can('orders.create')
                    <form method="POST" action="{{ route('portal.orders.documents.upload', $order) }}" enctype="multipart/form-data" class="card-footer stack">
                        @csrf
                        <x-field name="files[]" id="order-files" label="Send Files to Data At Ease" type="file" required multiple accept=".jpg,.jpeg,.png,.pdf,.heic,.webp,image/*,application/pdf" hint="Photos or PDFs, up to 10 MB each, 10 at a time." />
                        <div><button type="submit" class="btn btn-sm"><x-icon name="upload" /> Upload</button></div>
                    </form>
                @endcan
            </section>
            <section class="card" id="history">
                <div class="card-header"><h3>History</h3></div>
                <div class="card-body">
                    <ul class="timeline small">
                        @foreach ($timeline as $event)
                            <li><strong>{{ $event['title'] }}</strong>@if ($event['detail']) · {{ $event['detail'] }}@endif<div class="muted xsmall">{{ $event['at']->appDateTime() }}</div></li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>
    </div>
</x-layouts.portal>
