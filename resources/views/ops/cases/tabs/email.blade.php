{{-- Email Candidate: choose a template, change the text as needed, send. --}}
@php
    $applicant = $order->applicant;
    $sentTimes = \App\Support\Text::occurrences($emailsSent, fn ($l) => $l->event);
    $uses = \App\Models\VerificationTemplate::uses();
@endphp
<div class="compose-grid">
    <div class="stack">
    @if ($emailTemplate || auth('staff')->user()->can('cases.manage'))
        <form method="POST" action="{{ route('ops.cases.email', $order) }}" class="card">
            @csrf
            <input type="hidden" name="template_id" value="{{ $emailTemplate?->id }}">
            <div class="card-header row-between">
                <h3>{{ $emailTemplate?->name ?? 'New Email' }}</h3>
                @if ($emailTemplate)<span class="small muted">{{ $uses[$emailTemplate->section] ?? 'Any Email' }}</span>@endif
            </div>
            <div class="card-body stack">
                @if ($emailTemplate?->usesFullSsn())
                    <div class="alert alert-warning"><x-icon name="alert" /><span>This email includes the applicant's full SSN. Check the address before sending.</span></div>
                @endif
                <div class="grid grid-2">
                    <x-field name="to" id="candidate-to" label="To" type="email" required :value="old('to', $applicant->email)" hint="The candidate's email is filled in. Any other address can be used." />
                    <x-field name="cc" id="candidate-cc" label="Cc (Optional)" type="email" :value="old('cc')" />
                </div>
                <x-field name="subject" id="candidate-subject" label="Subject" required maxlength="255" :value="old('subject', $emailDraft['subject'])" />
                <x-field name="body" id="candidate-body" label="Email Text" type="textarea" rows="16" required :value="old('body', $emailDraft['body'])" hint="Change or add anything before sending. Placeholders still in braces, such as {employer}, must be replaced first." />
                <p class="small muted mb-0">Sent from Data At Ease's email address. Replies go to <strong>{{ $emailReplyTo }}</strong>. The send is recorded in the case history.</p>
            </div>
            @can('cases.manage')
                <div class="card-footer text-right"><button class="btn btn-primary"><x-icon name="mail" /> Send Email</button></div>
            @endcan
        </form>
    @endif

    {{-- Request Documents (round 24): email a secure link where the candidate uploads files and an optional note. --}}
    @can('cases.manage')
        <form method="POST" action="{{ route('ops.cases.document-requests.store', $order) }}" class="card" id="request-documents">
            @csrf
            <div class="card-header row-between"><h3>Request Documents</h3><span class="small muted">Secure Upload Link</span></div>
            <div class="card-body stack">
                <p class="small muted mt-0">The candidate gets a secure link to a page where they upload photos or PDFs and can add a note. Files arrive under Documents &amp; Report. The link works for {{ \App\Models\DocumentRequest::DAYS_VALID }} days.</p>
                <div class="grid grid-2">
                    <x-field name="request_to" id="request-to" label="To" type="email" required :value="old('request_to', $order->applicant->email)" hint="The candidate's email is filled in." />
                    <x-field name="request_cc" id="request-cc" label="Cc (Optional)" type="email" :value="old('request_cc')" />
                </div>
                <x-field name="request_subject" id="request-subject" label="Subject" required maxlength="255" :value="old('request_subject', $requestDraft['subject'])" />
                <x-field name="request_body" id="request-body" label="Email Text" type="textarea" rows="9" required :value="old('request_body', $requestDraft['body'])" hint="Say which documents are needed. The secure “Upload Documents” button and its expiry date are added below your text." />
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><x-icon name="upload" /> Send Secure Link</button></div>
        </form>
    @endcan
    </div>

    <aside class="stack">
        <section class="card">
            <div class="card-header row-between"><h3>Templates</h3>@can('templates.manage')<a href="{{ route('ops.verification-templates.index') }}" class="small">Manage Templates</a>@endcan</div>
            <div class="card-body">
                <ul class="template-list">
                    @forelse ($emailTemplates as $t)
                        <li><a href="{{ route('ops.cases.show', [$order, 'tab' => 'email', 'template' => $t->id]) }}" @if ($emailTemplate?->id === $t->id) aria-current="true" @endif>
                            <strong>{{ $t->name }}</strong><span class="xsmall muted">{{ $uses[$t->section] ?? 'Any Email' }}</span></a></li>
                    @empty
                        <li class="small muted">No templates yet. Add them under Templates.</li>
                    @endforelse
                </ul>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><h3>Sent Emails</h3></div>
            <div class="card-body">
                <ul class="attribution">
                    @forelse ($emailsSent as $log)
                        <li><span>@if ($log->event === 'document_request_sent')<strong>Upload link sent{{ \App\Support\Text::times($sentTimes[$log->id]) }}</strong><span class="xsmall muted"> · Request Documents · To {{ $log->new_values['to'] ?? '' }}@if (! empty($log->new_values['valid_until'])) · Valid until {{ \Illuminate\Support\Carbon::parse($log->new_values['valid_until'])->appDate() }}@endif</span>@else<strong>Email sent{{ \App\Support\Text::times($sentTimes[$log->id]) }}</strong><span class="xsmall muted"> · {{ $log->new_values['subject'] ?? $log->new_values['template'] ?? 'Email' }} · To {{ $log->new_values['to'] ?? '' }}</span>@endif</span><span class="xsmall muted nowrap">{{ $log->actor_name ?? 'System' }} · {{ $log->created_at->appDateTime() }}</span></li>
                    @empty
                        <li class="muted">No emails sent yet.</li>
                    @endforelse
                </ul>
            </div>
        </section>
    </aside>
</div>
