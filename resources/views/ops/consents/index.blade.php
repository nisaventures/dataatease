<x-layouts.ops title="Consent texts">
    <div class="page-header">
        <div>
            <h1>Consent texts</h1>
            <p>Disclosures and authorizations shown to applicants. Every change is a new version; applicants keep the version they signed.</p>
        </div>
        <div class="page-actions"><button type="button" class="btn btn-primary" data-modal-open="new-consent"><x-icon name="plus" /> New consent text</button></div>
    </div>

    <div class="alert alert-warning"><x-icon name="alert" /><span>The starting texts are drafts. Replace each with wording approved by your legal counsel before going live.</span></div>

    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Title</th><th>Jurisdiction</th><th>Signature</th><th>Current version</th><th>Status</th></tr></thead>
                <tbody>
                @foreach ($documents as $document)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.consents.edit', $document) }}">{{ $document->title }}</a><span class="cell-sub">{{ $document->key }}</span></td>
                        <td>{{ $document->jurisdiction }}</td>
                        <td>{{ $document->requires_signature ? 'E-signature' : 'Acknowledge' }}</td>
                        <td>v{{ $document->currentVersion?->version }}<span class="cell-sub">{{ $document->currentVersion?->created_at?->format('M j, Y') }}</span></td>
                        <td><span class="badge {{ $document->is_active ? 'badge-completed' : '' }}">{{ $document->is_active ? 'Active' : 'Inactive' }}</span>
                            @if (str_starts_with((string) $document->currentVersion?->body, '[DRAFT')) <span class="badge badge-ongoing">Draft wording</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <dialog class="modal" id="new-consent" aria-labelledby="new-consent-title">
        <form method="POST" action="{{ route('ops.consents.store') }}">
            @csrf
            <div class="modal-header"><h3 id="new-consent-title">New consent text</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <x-field name="title" label="Title" required />
                <x-field name="jurisdiction" label="Jurisdiction" value="US" required hint="Country code (US, GB) or country and state (US-CA)." />
                <x-field name="body" label="Wording" type="textarea" rows="8" required hint="Use {company} where the client's name should appear." />
                <label class="check"><input type="checkbox" name="requires_signature" value="1"> Applicant must e-sign</label>
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Create</button></div>
        </form>
    </dialog>
    @if ($errors->any())<span hidden data-open-modal="new-consent"></span>@endif
</x-layouts.ops>
