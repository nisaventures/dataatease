<x-layouts.ops title="Data Migration">
    <div class="page-header">
        <div>
            <h1>Data Migration</h1>
            <p>Import clients, users, orders, applicants, findings, and documents from the previous Data At Ease system. Start with a test run, which shows exactly what would be imported without saving anything.</p>
        </div>
    </div>

    <div class="grid grid-2 mb-2 align-start">
        <section class="card">
            <div class="card-header row-between"><h2>Previous System Database</h2>@if (! $problem)<span class="badge badge-completed">Connected</span>@else<span class="badge badge-requested">Not connected</span>@endif</div>
            <div class="card-body stack">
                @if ($problem)
                    <div class="alert alert-warning"><x-icon name="alert" /><span>{{ $problem }}</span></div>
                    <ol class="small stack">
                        <li>In cPanel &gt; MySQL Databases, create an empty database (for example, <code>dataatease_old</code>) and give your database user access to it.</li>
                        <li>In phpMyAdmin, import a recent backup of the old database into it.</li>
                        <li>Add to the <code>.env</code> file: <code>LEGACY_DB_DATABASE</code>, <code>LEGACY_DB_USERNAME</code>, <code>LEGACY_DB_PASSWORD</code>.</li>
                        <li>Copy the old <code>admin/upload</code> folder onto the server, outside <code>public_html</code>, and set <code>LEGACY_UPLOAD_PATH</code> to it.</li>
                    </ol>
                @else
                    <p class="small mt-0">Database <code>{{ $database }}</code>. Read only: nothing in it is changed.</p>
                    <dl class="kv">
                        @foreach ($tables as $t)<dt>{{ $t['label'] }}</dt><dd class="num">{{ $t['count'] === null ? 'table missing' : number_format($t['count']) }}</dd>@endforeach
                        <dt>Search Findings</dt><dd class="num">{{ number_format($findings) }}</dd>
                    </dl>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('ops.migration.run') }}" class="card">
            @csrf
            <div class="card-header"><h2>Run</h2></div>
            <div class="card-body stack">
                <x-field name="files" label="Upload Folder of the Previous System" :value="old('files', $defaultFiles)" placeholder="/home/USER/legacy-upload" hint="Full path on this server. Leave empty to import without documents (you can run again later)." />
                <div class="form-grid">
                    <x-field name="stale_days" label="Unstarted Requests Older than (Days)" type="number" min="0" max="3650" :value="old('stale_days', 90)" hint="Imported as canceled." />
                    <x-field name="skip_clients" label="Leave Out Clients (Old Numbers)" :value="old('skip_clients')" placeholder="1, 11" hint="For example, the Test Company." />
                </div>
                <x-field name="confirm" label="To Import for Real, Type IMPORT" :value="old('confirm')" autocomplete="off" hint="Not needed for a test run." />
            </div>
            <div class="card-footer row">
                <button name="mode" value="dry_run" class="btn" @disabled($problem)><x-icon name="refresh" /> Test Run</button>
                <button name="mode" value="import" class="btn btn-primary" @disabled($problem)><x-icon name="download" /> Import</button>
                <span class="small muted">Can take a few minutes. Keep this page open.</span>
            </div>
        </form>
    </div>

    <div class="table-wrap mb-2">
        <div class="table-toolbar"><strong>Runs</strong><span class="small muted">Each run keeps its reconciliation report</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Run</th><th>Status</th><th>Started</th><th class="text-right">Orders Imported</th><th class="text-right">Already There</th><th class="text-right">Problems</th></tr></thead>
                <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.migration.show', $run) }}">{{ $run->label() }}</a><span class="cell-sub">{{ $run->startedBy?->name ?? 'Command line' }}</span></td>
                        <td>@include('ops.migration._status', ['run' => $run])</td>
                        <td class="nowrap">{{ $run->started_at?->appDateTime() }}</td>
                        <td class="text-right num">{{ number_format($run->counts['orders']['imported'] ?? 0) }}</td>
                        <td class="text-right num">{{ number_format($run->counts['orders']['already'] ?? 0) }}</td>
                        <td class="text-right num {{ $run->totalProblems() ? 'text-danger' : '' }}">{{ number_format($run->totalProblems()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><x-icon name="archive" /><p>No runs yet. Start with a test run.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <section class="card">
        <div class="card-header"><h2>Invite Imported Client Users</h2></div>
        <div class="card-body stack">
            <p class="small mt-0">Passwords from the previous system are not carried over. Each imported user receives an email to choose a new password (the link is valid for 72 hours; send again if it expires).
                <strong>{{ $pendingUsers }}</strong> of {{ $importedUsers }} imported users have not signed in yet.</p>
            @if ($mailProblem)<div class="alert alert-info"><x-icon name="mail" /><span>{{ $mailProblem }}</span></div>@endif
            <form method="POST" action="{{ route('ops.migration.invite') }}" class="row" data-confirm="Send invitation emails now?">
                @csrf
                <label class="sr-only" for="invite-client">Client</label>
                <select id="invite-client" name="client" class="select">
                    <option value="">All imported clients</option>
                    @foreach ($clients as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
                <button class="btn btn-primary" @disabled(! $pendingUsers)><x-icon name="mail" /> Send Invitations</button>
            </form>
        </div>
    </section>
</x-layouts.ops>
