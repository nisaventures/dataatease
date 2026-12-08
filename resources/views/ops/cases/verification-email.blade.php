@php $applicant = $order->applicant; @endphp
<x-layouts.ops :title="'Verification email – '.$applicant->fullName()">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.cases.index') }}">Work queues</a> <span>/</span> <a href="{{ route('ops.cases.show', [$order, 'tab' => 'applicant']) }}">{{ $order->reference }}</a> <span>/</span> <span>Verification email</span></div>
            <h1>Verification email</h1>
            <p>{{ $schema->label() }}: <strong>{{ $schema->summary($entry->data) }}</strong> · {{ $applicant->fullName() }} · {{ $order->company->name }}</p>
        </div>
    </div>

    <div class="compose-grid">
        <form method="POST" action="{{ route('ops.cases.verification-email.send', [$order, $entry->id]) }}" class="card">
            @csrf
            <input type="hidden" name="template_id" value="{{ $template->id }}">
            <div class="card-header widget-head">
                <h3>Email</h3>
                @if ($templates->count() > 1)
                    <div class="segmented" role="group" aria-label="Template">
                        @foreach ($templates as $t)<a href="{{ route('ops.cases.verification-email', [$order, $entry->id, 'template' => $t->id]) }}" aria-pressed="{{ $t->id === $template->id ? 'true' : 'false' }}">{{ $t->name }}</a>@endforeach
                    </div>
                @endif
            </div>
            <div class="card-body stack">
                @if ($template->usesFullSsn())
                    <div class="alert alert-warning"><x-icon name="alert" /><span>This email includes the applicant's full SSN. Send it only to a confirmed HR, payroll or registrar address.</span></div>
                @endif
                <div class="grid grid-2">
                    <x-field name="to" label="To" type="email" required :value="old('to', $to)" placeholder="hr@employer.com" hint="The employer's, school's or board's verification address." />
                    <x-field name="cc" label="Cc (optional)" type="email" :value="old('cc')" />
                </div>
                <x-field name="subject" label="Subject" required maxlength="255" :value="old('subject', $draft['subject'])" />
                <x-field name="body" label="Email text" type="textarea" rows="16" required :value="old('body', $draft['body'])" hint="Check and edit before sending. Empty placeholders mean the applicant did not give that detail." />
                <p class="small muted mb-0">Sent from Data At Ease's email address. Replies go to <strong>{{ $replyTo }}</strong>. The send is logged as a contact attempt on this entry and in the case history.</p>
            </div>
            <div class="card-footer row-between">
                <a href="{{ route('ops.cases.show', [$order, 'tab' => 'applicant']) }}" class="btn btn-ghost">Cancel</a>
                <button class="btn btn-primary"><x-icon name="mail" /> Send email</button>
            </div>
        </form>

        <aside class="stack">
            <section class="card">
                <div class="card-header"><h3>Applicant</h3></div>
                <div class="card-body">
                    <dl class="kv">
                        <dt>Name</dt><dd>{{ $applicant->fullName() }}</dd>
                        @if ($applicant->other_names)<dt>Other names</dt><dd>{{ $applicant->other_names }}</dd>@endif
                        <dt>Date of birth</dt><dd>{{ $applicant->date_of_birth ? \App\Support\DateFormat::display($applicant->date_of_birth) : '—' }}</dd>
                        <dt>{{ $applicant->national_id_type === 'ssn' ? 'SSN' : 'ID number' }}</dt>
                        <dd><span id="full-id" class="reveal">{{ $applicant->maskedNationalId() ?? '—' }}</span>
                            @if ($applicant->national_id_last4)<button type="button" class="btn btn-sm btn-ghost" data-reveal-id="{{ route('ops.cases.reveal-id', $order) }}" aria-controls="full-id"><x-icon name="eye" /> Show</button>@endif</dd>
                        <dt>Email</dt><dd>{{ $applicant->email }}</dd>
                        <dt>Phone</dt><dd>{{ $applicant->phone ?: '—' }}</dd>
                        <dt>Order ID</dt><dd>{{ $order->reference }}</dd>
                        <dt>Client</dt><dd>{{ $order->company->name }}</dd>
                    </dl>
                </div>
            </section>
            <section class="card">
                <div class="card-header"><h3>{{ $schema->label() }}</h3></div>
                <div class="card-body">
                    <dl class="kv">
                        @foreach ($schema->fields() as $key => $field)
                            @continue(! isset($entry->data[$key]) || $entry->data[$key] === '')
                            <dt>{{ $field['label'] }}</dt><dd>{{ $schema->display($key, $entry->data[$key]) }}</dd>
                        @endforeach
                    </dl>
                </div>
            </section>
        </aside>
    </div>
</x-layouts.ops>
