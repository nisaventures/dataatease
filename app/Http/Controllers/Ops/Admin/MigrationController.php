<?php

namespace App\Http\Controllers\Ops\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\LegacyImport;
use App\Services\AccountInvitations;
use App\Services\Legacy\LegacyImporter;
use App\Services\Legacy\LegacySchema;
use App\Services\Legacy\LegacySource;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Operations Console > Data migration (Part 10): test runs, import, reconciliation reports, rollback, invitations. */
class MigrationController extends Controller
{
    public function index(): View
    {
        $source = new LegacySource;
        $problem = $source->check();
        $tables = $problem ? [] : collect(['company' => 'Clients', 'users' => 'Client users', 'packages' => 'Requests', 'registerapplicant' => 'Applicants',
            'reportmainstate' => 'Cases with a status', 'applicantdocs' => 'Applicant documents', 'downloadreport' => 'Uploaded reports'])
            ->map(fn ($label, $table) => ['label' => $label, 'count' => $source->count($table)]);
        $findings = $problem ? null : collect(LegacySchema::RESULT_TABLES)->keys()->sum(fn ($t) => (int) $source->count($t));

        $imported = ClientUser::whereNotNull('imported_at');

        return view('ops.migration.index', [
            'problem' => $problem,
            'database' => config('database.connections.legacy.database'),
            'tables' => $tables,
            'findings' => $findings,
            'runs' => LegacyImport::with('startedBy')->latest('id')->limit(30)->get(),
            'defaultFiles' => (string) config('screening.legacy_upload_path'),
            'pendingUsers' => (clone $imported)->where('is_active', true)->whereNull('last_login_at')->whereNull('password_changed_at')->count(),
            'importedUsers' => (clone $imported)->count(),
            'clients' => Company::whereNotNull('legacy_id')->orderBy('name')->get(['id', 'name']),
            'mailProblem' => AccountInvitations::deliveryProblem(),
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:dry_run,import'],
            'files' => ['nullable', 'string', 'max:500'],
            'stale_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'skip_clients' => ['nullable', 'string', 'max:200', 'regex:/^[\d,\s]*$/'],
            'confirm' => ['required_if:mode,import', 'nullable', 'in:IMPORT'],
        ], ['confirm.*' => 'Type IMPORT to confirm the real import.', 'skip_clients.regex' => 'Use client numbers separated by commas, for example, 1, 11.']);

        if ($data['files'] && ! is_dir($data['files'])) {
            return back()->withInput()->withErrors(['files' => 'This folder does not exist on the server.']);
        }

        $run = (new LegacyImporter(new LegacySource))->run([
            'dry_run' => $data['mode'] === 'dry_run',
            'files' => $data['files'] ?: null,
            'stale_days' => (int) $data['stale_days'],
            'skip_companies' => array_values(array_filter(array_map('intval', preg_split('/[\s,]+/', (string) $data['skip_clients'])))),
        ], $request->user('staff'));

        return redirect()->route('ops.migration.show', $run)->with($run->status === 'failed' ? 'warning' : 'status',
            $run->status === 'failed' ? $run->label().' failed: '.$run->error : $run->label().' finished.'.($run->isDryRun() ? ' Nothing was kept.' : ''));
    }

    public function show(LegacyImport $run, Request $request): View
    {
        $entity = (string) $request->query('entity', '');

        return view('ops.migration.show', [
            'run' => $run,
            'problems' => collect($run->problems ?? [])->when($entity !== '', fn ($p) => $p->where('entity', $entity))->values(),
            'entity' => $entity,
            'blocker' => $run->isDryRun() || $run->status !== 'finished' ? null : LegacyImporter::rollbackBlocker($run),
        ]);
    }

    public function problems(LegacyImport $run): StreamedResponse
    {
        return Csv::download('migration-'.$run->id.'-problems.csv', ['Area', 'Legacy table', 'Legacy id', 'Problem'],
            collect($run->problems ?? [])->map(fn ($p) => [LegacyImporter::ENTITIES[$p['entity']] ?? $p['entity'], $p['table'], $p['id'], $p['message']]));
    }

    public function rollback(Request $request, LegacyImport $run): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:ROLL BACK']], ['confirm.*' => 'Type ROLL BACK to confirm.']);
        try {
            LegacyImporter::rollback($run, $request->user('staff'));
        } catch (Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('ops.migration.index')->with('status', $run->label().' was rolled back: everything it created has been deleted.');
    }

    /** Send "choose your password" invitations to imported client users who have not signed in yet (Section 17). */
    public function invite(Request $request, AccountInvitations $invitations): RedirectResponse
    {
        $data = $request->validate(['client' => ['nullable', 'integer']]);
        $users = ClientUser::whereNotNull('imported_at')->where('is_active', true)->whereNull('last_login_at')->whereNull('password_changed_at')
            ->when($data['client'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->get();

        $sent = 0;
        $failed = [];
        foreach ($users as $user) {
            $result = $invitations->invite($user, $request->user('staff'));
            $result['sent'] ? $sent++ : $failed[] = $user->email;
        }

        return back()->with($failed ? 'warning' : 'status', "Invitations sent to {$sent} imported ".str('user')->plural($sent).'.'
            .($failed ? ' Not sent to: '.implode(', ', array_slice($failed, 0, 10)).'.' : ''));
    }
}
