<x-layouts.ops :title="$event['label']">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.templates.index') }}">Email templates</a> <span>/</span> <span>{{ $event['label'] }}</span></div>
            <h1>{{ $event['label'] }}</h1>
            <p>{{ $event['description'] }}</p>
        </div>
    </div>

    @if ($clients->isNotEmpty())
        <form method="GET" action="{{ route('ops.templates.edit', $key) }}" class="row mb-2" data-no-loading>
            <label class="label mb-0" for="client">Wording for</label>
            <select id="client" name="client" class="select" data-autosubmit-select>
                <option value="">Everyone (standard)</option>
                @foreach ($clients as $c)<option value="{{ $c->id }}" @selected($company?->id === $c->id)>{{ $c->name }} only</option>@endforeach
            </select>
        </form>
    @endif

    <div class="grid grid-2">
        <form method="POST" action="{{ route('ops.templates.save', $key) }}" class="card">
            @csrf
            <input type="hidden" name="company_id" value="{{ $company?->id }}">
            <div class="card-header"><h3>{{ $company ? 'Wording for '.$company->name : 'Standard wording' }}</h3>@if (! $template)<span class="badge no-dot">{{ $company ? 'Uses the standard wording' : 'Built-in' }}</span>@endif</div>
            <div class="card-body">
                <x-field name="subject" label="Subject" :value="$subject" required />
                <x-field name="body" label="Message" type="textarea" rows="7" :value="$body" required hint="Leave a blank line between paragraphs. The button and the security note are added automatically." />
                <p class="small muted mb-0">Placeholders:
                    @foreach (\App\Http\Controllers\Ops\Admin\TemplateController::PLACEHOLDERS as $ph => $label)<code title="{{ $label }}">{{ $ph }}</code>@if (! $loop->last), @endif @endforeach
                </p>
            </div>
            <div class="card-footer row-between">
                @if ($template)
                    <button type="submit" form="reset-form" class="btn btn-ghost">{{ $company ? 'Remove client wording' : 'Restore built-in wording' }}</button>
                @else
                    <span></span>
                @endif
                <button type="submit" class="btn btn-primary"><x-icon name="check" /> Save</button>
            </div>
        </form>
        @if ($template)
            <form method="POST" action="{{ route('ops.templates.reset', $key) }}" id="reset-form" data-confirm="Discard this wording?">@csrf @method('DELETE')<input type="hidden" name="company_id" value="{{ $company?->id }}"></form>
        @endif

        <section class="card">
            <div class="card-header"><h3>Preview</h3><span class="small muted">With sample details</span></div>
            <div class="card-body email-preview">
                <p class="small muted mt-0">Subject: <strong>{{ strtr($subject, $sample) }}</strong></p>
                <div class="email-sheet">
                    <p><strong>Hello Alex,</strong></p>
                    @foreach (preg_split("/\n{2,}/", trim(strtr($body, $sample))) as $p)<p class="pre-wrap">{{ $p }}</p>@endforeach
                    <p><span class="btn btn-primary btn-sm">{{ $event['action'] ?? 'Open' }}</span></p>
                    <p class="small">For your security, this email contains no personal details or attachments. Please sign in to view the full details.</p>
                    <p>Thank you,<br>Data At Ease</p>
                </div>
            </div>
        </section>
    </div>
</x-layouts.ops>
