<x-layouts.ops :title="$document->title">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.forms.index') }}">Applicant Forms</a> <span>/</span> <a href="{{ route('ops.consents.index') }}">Consent Texts</a> <span>/</span> <span>{{ $document->title }}</span></div>
            <h1>{{ $document->title }}</h1>
            <p>{{ $document->jurisdiction }} · {{ $document->requires_signature ? 'E-signature' : 'Acknowledge' }} · Current version v{{ $document->currentVersion?->version }}</p>
        </div>
    </div>

    <div class="grid grid-3">
        <form method="POST" action="{{ route('ops.consents.publish', $document) }}" class="card span-2">
            @csrf
            <div class="card-header"><h3>Wording</h3></div>
            <div class="card-body">
                <x-field name="body" label="Text" type="textarea" rows="14" :value="$document->currentVersion?->body" required hint="Use {company} for the client's name and {applicant} for the applicant's name. Publishing creates version {{ ($document->currentVersion?->version ?? 0) + 1 }}." />
                <x-field name="change_note" label="What Changed and Why" required />
            </div>
            <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Publish New Version</button></div>
        </form>

        <div class="stack">
            <form method="POST" action="{{ route('ops.consents.update', $document) }}" class="card">
                @csrf @method('PUT')
                <div class="card-header"><h3>Details</h3></div>
                <div class="card-body">
                    <x-field name="title" label="Title" :value="$document->title" id="d-title" required />
                    <x-field name="jurisdiction" label="Jurisdiction" :value="$document->jurisdiction" required />
                    <div class="stack">
                        <label class="check"><input type="checkbox" name="requires_signature" value="1" @checked($document->requires_signature)> Applicant must e-sign</label>
                        <label class="check"><input type="checkbox" name="is_active" value="1" @checked($document->is_active)> Active (can be added to forms and products)</label>
                    </div>
                </div>
                <div class="card-footer text-right"><button type="submit" class="btn"><x-icon name="check" /> Save Details</button></div>
            </form>

            <section class="card">
                <div class="card-header"><h3>Versions</h3></div>
                <div class="card-body">
                    <ul class="timeline small">
                        @foreach ($document->versions as $version)
                            <li>
                                <strong>v{{ $version->version }}</strong> · {{ $version->change_note }}
                                <div class="muted xsmall">{{ $version->created_at->appDateTime() }} · {{ $version->author?->name ?? 'System' }}</div>
                                @unless ($loop->first)
                                    <details class="mt-1"><summary class="xsmall">Show Text</summary><div class="consent-text mt-1">{{ $version->body }}</div></details>
                                @endunless
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>
    </div>
</x-layouts.ops>
