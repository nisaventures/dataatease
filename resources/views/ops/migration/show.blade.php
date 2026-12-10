@php use App\Services\Legacy\LegacyImporter; @endphp
<x-layouts.ops :title="$run->label()">
    <nav class="breadcrumbs" aria-label="Breadcrumb"><a href="{{ route('ops.migration.index') }}">Data migration</a><span aria-hidden="true">/</span><span>{{ $run->label() }}</span></nav>
    <div class="page-header">
        <div>
            <h1>{{ $run->label() }} @include('ops.migration._status', ['run' => $run])</h1>
            <p>{{ $run->isDryRun() ? 'Test run: shows what an import would do. Nothing was kept.' : 'Import.' }}
                Started {{ $run->started_at?->appDateTime() }} by {{ $run->startedBy?->name ?? 'the command line' }}@if ($run->finished_at), took {{ $run->started_at->diffForHumans($run->finished_at, true) }}@endif.
                @if ($run->options['files'] ?? null) Upload folder <code>{{ $run->options['files'] }}</code>.@else No upload folder: documents not copied.@endif
                @if ($run->options['skip_companies'] ?? []) Left out clients {{ implode(', ', $run->options['skip_companies']) }}.@endif</p>
        </div>
        <div class="page-actions"><a href="{{ route('ops.migration.problems', $run) }}" class="btn"><x-icon name="download" /> Problems CSV</a></div>
    </div>

    @if ($run->error)<div class="alert alert-warning"><x-icon name="alert" /><span>{{ $run->error }}</span></div>@endif

    <div class="table-wrap mb-2">
        <div class="table-toolbar"><strong>Reconciliation</strong><span class="small muted">Rows in the previous system and what happened to them</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Data</th><th class="text-right">In previous system</th><th class="text-right">{{ $run->isDryRun() ? 'Would import' : 'Imported' }}</th><th class="text-right">Already imported</th><th class="text-right">Left out</th><th class="text-right">Problems</th></tr></thead>
                <tbody>
                @foreach ($run->counts ?? [] as $key => $c)
                    <tr>
                        <td class="cell-primary">{{ LegacyImporter::ENTITIES[$key] ?? $key }}</td>
                        <td class="text-right num">{{ number_format($c['legacy']) }}</td>
                        <td class="text-right num"><strong>{{ number_format($c['imported']) }}</strong></td>
                        <td class="text-right num">{{ number_format($c['already']) }}</td>
                        <td class="text-right num">{{ number_format($c['skipped']) }}</td>
                        <td class="text-right num">@if ($c['problems'])<a href="{{ route('ops.migration.show', [$run, 'entity' => $key]) }}#problems" class="text-danger">{{ number_format($c['problems']) }}</a>@else 0 @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($run->spot_checks)
        <div class="table-wrap mb-2">
            <div class="table-toolbar"><strong>Spot checks</strong><span class="small muted">Cases spread across the import, compared with the previous system. Open a few and compare them with the old screens.</span></div>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Old order</th><th>Name (old → new)</th><th class="text-right">Searches (old → new)</th><th>Status</th><th class="text-right">Findings</th><th class="text-right">Applicant details</th><th>SSN</th></tr></thead>
                    <tbody>
                    @foreach ($run->spot_checks as $s)
                        <tr>
                            <td class="nowrap">@if (! $run->isDryRun() && ($o = \App\Models\Order::where('reference', $s['reference'])->first()))<a href="{{ route('ops.cases.show', $o) }}">{{ $s['reference'] }}</a>@else{{ $s['reference'] }}@endif</td>
                            <td>{{ $s['legacy_name'] }} → {{ $s['new_name'] }}</td>
                            <td class="text-right num {{ $s['legacy_searches'] !== $s['new_searches'] ? 'text-danger' : '' }}">{{ $s['legacy_searches'] }} → {{ $s['new_searches'] }}</td>
                            <td><x-status-badge :status="$s['status']" /></td>
                            <td class="text-right num">{{ $s['findings'] }}</td>
                            <td class="text-right num">{{ $s['entries'] }}</td>
                            <td>{!! $s['ssn_matches'] ? '<span class="badge badge-completed">Matches</span>' : '<span class="badge badge-requested">Differs</span>' !!}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="table-wrap mb-2" id="problems">
        <div class="table-toolbar">
            <strong>Problems</strong>
            <span class="small muted">@if ($entity){{ LegacyImporter::ENTITIES[$entity] ?? $entity }} only · <a href="{{ route('ops.migration.show', $run) }}#problems">Show all</a>@else Rows that could not be imported as they were @endif</span>
        </div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Area</th><th>Legacy row</th><th>Problem</th></tr></thead>
                <tbody>
                @forelse ($problems->take(500) as $p)
                    <tr><td class="nowrap">{{ LegacyImporter::ENTITIES[$p['entity']] ?? $p['entity'] }}</td><td class="nowrap small">{{ $p['table'] }}@if ($p['id']) #{{ $p['id'] }}@endif</td><td class="small">{{ $p['message'] }}</td></tr>
                @empty
                    <tr><td colspan="3"><div class="empty"><x-icon name="check-circle" /><p>No problems.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($problems->count() > 500)<div class="table-toolbar"><span class="small muted">Showing 500 of {{ number_format($problems->count()) }}. Download the CSV for all.</span></div>@endif
    </div>

    @if (! $run->isDryRun() && $run->status === 'finished')
        <section class="card tone-border-danger">
            <div class="card-header"><h2>Roll back this import</h2></div>
            <div class="card-body stack">
                <p class="small mt-0">Deletes every client, user, order, applicant, finding, document and message this import created, so you can fix the old data and import again. Use it only before going live.</p>
                @if ($blocker)
                    <div class="alert alert-info"><x-icon name="info" /><span>{{ $blocker }}</span></div>
                @else
                    <form method="POST" action="{{ route('ops.migration.rollback', $run) }}" class="row">
                        @csrf
                        <x-field name="confirm" label="Type ROLL BACK to confirm" autocomplete="off" />
                        <button class="btn btn-danger"><x-icon name="trash" /> Roll back</button>
                    </form>
                @endif
            </div>
        </section>
    @endif
</x-layouts.ops>
