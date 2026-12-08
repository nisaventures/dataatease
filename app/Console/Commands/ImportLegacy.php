<?php

namespace App\Console\Commands;

use App\Models\LegacyImport;
use App\Services\Legacy\LegacyImporter;
use App\Services\Legacy\LegacySource;
use Illuminate\Console\Command;
use Throwable;

/** Data migration from the legacy system (Part 10). Same engine as Operations Console > Data migration. */
class ImportLegacy extends Command
{
    protected $signature = 'dae:import-legacy
        {--dry-run : Test run: report what would be imported, keep nothing}
        {--files= : Path to the old admin/upload folder (documents, signatures, reports)}
        {--stale-days=90 : Requests the applicant never submitted, older than this, are imported as cancelled}
        {--skip-clients= : Legacy client ids to leave out, comma separated (for example 1,11)}
        {--rollback= : Roll back the import with this run number}';

    protected $description = 'Import clients, users, orders, applicants, findings and documents from the old Data At Ease database';

    public function handle(): int
    {
        if ($id = $this->option('rollback')) {
            $run = LegacyImport::find($id);
            if (! $run) {
                $this->error("There is no run #{$id}.");

                return self::FAILURE;
            }
            if ($blocker = LegacyImporter::rollbackBlocker($run)) {
                $this->error($blocker);

                return self::FAILURE;
            }
            if (! $this->confirm("Delete everything import #{$run->id} created?")) {
                return self::FAILURE;
            }
            try {
                LegacyImporter::rollback($run);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info("Import #{$run->id} rolled back.");

            return self::SUCCESS;
        }

        $run = (new LegacyImporter(new LegacySource))->run([
            'dry_run' => (bool) $this->option('dry-run'),
            'files' => $this->option('files'),
            'stale_days' => (int) $this->option('stale-days'),
            'skip_companies' => array_filter(array_map('intval', explode(',', (string) $this->option('skip-clients')))),
        ]);

        if ($run->status === 'failed') {
            $this->error($run->label().' failed: '.$run->error);

            return self::FAILURE;
        }

        $this->info($run->label().' finished'.($run->isDryRun() ? ' (nothing was kept).' : '.'));
        $this->table(['', 'Legacy', 'Imported', 'Already there', 'Skipped', 'Problems'],
            collect($run->counts)->map(fn ($c, $key) => [LegacyImporter::ENTITIES[$key], $c['legacy'], $c['imported'], $c['already'], $c['skipped'], $c['problems']])->values()->all());
        foreach (array_slice($run->problems ?? [], 0, 20) as $p) {
            $this->line("  · {$p['table']} #{$p['id']}: {$p['message']}");
        }
        if (count($run->problems ?? []) > 20) {
            $this->line('  … see the full report in Operations Console > Data migration.');
        }

        return self::SUCCESS;
    }
}
