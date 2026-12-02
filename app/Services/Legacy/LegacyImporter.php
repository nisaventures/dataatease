<?php

namespace App\Services\Legacy;

use App\Models\Applicant;
use App\Models\ApplicantEntry;
use App\Models\Bundle;
use App\Models\ClientUser;
use App\Models\Company;
use App\Models\ConsentDocumentVersion;
use App\Models\Document;
use App\Models\LegacyImport;
use App\Models\LegacyImportMap;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\OrderSearch;
use App\Models\Product;
use App\Models\SearchResult;
use App\Models\StaffUser;
use App\Services\Notifier;
use App\Services\OrderPlacement;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Data migration from the legacy Data@Ease system (Section 17).
 *
 * Reads the old database (connection "legacy") and creates clients, client
 * users, packages, orders with their applicants, applicant information,
 * consents and signatures, searches with their status and findings,
 * verifications, documents, client messages and third-party fees.
 *
 *  - Test run: everything is done inside a transaction that is rolled back,
 *    so nothing is kept; the reconciliation report shows what would happen.
 *  - Import: each order is imported in its own transaction. Every new record
 *    is listed in legacy_import_map, so running again skips what is already
 *    there and a whole import can be rolled back.
 *
 * Individual records are not written to the audit history (that would add
 * hundreds of thousands of "created" entries); each run is recorded as one
 * audit event with its counts. SSNs are encrypted on the way in. Passwords
 * are not carried over: imported users set a new one from an invitation.
 */
class LegacyImporter
{
    public const ENTITIES = [
        'clients' => 'Clients', 'bundles' => 'Packages', 'client_users' => 'Client users', 'orders' => 'Orders and applicants',
        'applicant_information' => 'Applicant information', 'consents' => 'Consents and signatures', 'searches' => 'Searches',
        'findings' => 'Findings', 'verifications' => 'Verifications', 'documents' => 'Documents', 'messages' => 'Client messages',
        'fees' => 'Third-party fees',
    ];

    private const MAX_PROBLEMS = 2000;

    private const SAFE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'txt'];

    private LegacyImport $run;

    private bool $dry = false;

    private ?string $filesDir = null;

    private int $staleDays = 90;

    /** @var list<int> */
    private array $skipCompanies = [];

    private array $counts = [];

    private array $problems = [];

    /** "table:key" => model id */
    private array $map = [];

    /** legacy product id => Product */
    private array $products = [];

    /** legacy applicant (registerapplicant) id => ['order' => Order, 'searches' => [legacy product id => OrderSearch]] */
    private array $cases = [];

    /** link token => legacy applicant id */
    private array $tokens = [];

    /** legacy package id => legacy applicant id (or "p<package>" when never registered) */
    private array $packageCases = [];

    private array $spot = [];

    /** @var list<string> files copied in this run (deleted again if a transaction fails) */
    private array $copied = [];

    public function __construct(private LegacySource $source) {}

    /**
     * @param  array{dry_run?: bool, files?: ?string, stale_days?: int, skip_companies?: list<int>}  $options
     */
    public function run(array $options = [], ?StaffUser $by = null): LegacyImport
    {
        $this->dry = (bool) ($options['dry_run'] ?? false);
        $this->filesDir = ($options['files'] ?? null) ? rtrim((string) $options['files'], '/\\') : null;
        $this->staleDays = (int) ($options['stale_days'] ?? 90);
        $this->skipCompanies = array_values(array_map('intval', $options['skip_companies'] ?? []));
        $this->counts = array_map(fn () => ['legacy' => 0, 'imported' => 0, 'already' => 0, 'skipped' => 0, 'problems' => 0], self::ENTITIES);

        $this->run = LegacyImport::create([
            'mode' => $this->dry ? 'dry_run' : 'import', 'status' => 'running', 'started_by' => $by?->id, 'started_at' => now(),
            'options' => ['files' => $this->filesDir, 'stale_days' => $this->staleDays, 'skip_companies' => $this->skipCompanies],
        ]);

        if ($problem = $this->source->check()) {
            return $this->finish('failed', $problem);
        }

        @set_time_limit(0);
        $notifier = app(Notifier::class);
        $wasMuted = $notifier->muted;
        $notifier->muted = true;

        try {
            Audit::withoutAuditing(function () {
                if ($this->dry) {
                    DB::beginTransaction();
                }
                try {
                    $this->loadExisting();
                    $this->importCompanies();
                    $this->importBundles();
                    $this->importUsers();
                    $this->importOrders();
                    $this->importFees();
                    $this->importMessages();
                    $this->spotChecks();
                } finally {
                    if ($this->dry) {
                        DB::rollBack();
                    }
                }
            });
        } catch (Throwable $e) {
            report($e);

            return $this->finish('failed', $e->getMessage());
        } finally {
            $notifier->muted = $wasMuted;
        }

        foreach ($this->source->tableProblems as $table => $message) {
            $this->problem('orders', $table, null, "Table {$table} {$message}");
        }

        return $this->finish('finished');
    }

    private function finish(string $status, ?string $error = null): LegacyImport
    {
        $this->run->update([
            'status' => $status, 'error' => $error, 'finished_at' => now(),
            'counts' => $this->counts, 'problems' => array_slice($this->problems, 0, self::MAX_PROBLEMS), 'spot_checks' => $this->spot,
        ]);
        Audit::event($this->dry ? 'legacy_test_run' : 'legacy_import', null, [
            'run' => $this->run->id, 'status' => $status,
            'imported' => collect($this->counts)->map(fn ($c) => $c['imported'])->filter()->all(),
            'problems' => collect($this->counts)->sum('problems'),
        ]);

        return $this->run->fresh();
    }

    // ------------------------------------------------------------------ bookkeeping

    private function loadExisting(): void
    {
        foreach (LegacyImportMap::query()->get(['legacy_table', 'legacy_key', 'model_id']) as $m) {
            $this->map[$m->legacy_table.':'.$m->legacy_key] = $m->model_id;
        }
        $this->products = Product::withTrashed()->whereNotNull('legacy_id')->with('resultFields')->get()->keyBy('legacy_id')->all();
    }

    private function mapped(string $table, string|int|null $key): ?int
    {
        return $key === null || $key === '' ? null : ($this->map[$table.':'.$key] ?? null);
    }

    private function remember(string $table, string|int $key, Model $model): void
    {
        LegacyImportMap::create([
            'legacy_import_id' => $this->run->id, 'legacy_table' => $table, 'legacy_key' => (string) $key,
            'model_type' => $model->getMorphClass(), 'model_id' => $model->getKey(),
        ]);
        $this->map[$table.':'.$key] = $model->getKey();
    }

    private function count(string $entity, string $what, int $n = 1): void
    {
        $this->counts[$entity][$what] += $n;
    }

    private function problem(string $entity, string $table, string|int|null $id, string $message): void
    {
        $this->counts[$entity]['problems']++;
        if (count($this->problems) < self::MAX_PROBLEMS) {
            $this->problems[] = ['entity' => $entity, 'table' => $table, 'id' => $id === null ? null : (string) $id, 'message' => $message];
        }
    }

    // ------------------------------------------------------------------ clients, packages, users

    private function importCompanies(): void
    {
        $userCounts = collect($this->source->all('users'))->countBy('company');

        foreach ($this->source->rows('company') as $row) {
            $this->count('clients', 'legacy');
            $id = (int) $row['id'];
            if (in_array($id, $this->skipCompanies, true)) {
                $this->count('clients', 'skipped');

                continue;
            }
            if ($this->mapped('company', $id)) {
                $this->count('clients', 'already');

                continue;
            }
            if ($existing = Company::withTrashed()->where('legacy_id', $id)->first()) {
                $this->map['company:'.$id] = $existing->id;
                $this->count('clients', 'already');

                continue;
            }

            $company = new Company([
                'name' => Str::limit($row['name'] ?: 'Client '.$id, 250, ''),
                'email' => LegacyValues::email($row['email']),
                'phone' => LegacyValues::text($row['phone'], 40),
                'address_line1' => LegacyValues::text($row['address'], 255),
                'postal_code' => LegacyValues::text($row['zip'], 20),
                'country_code' => 'US',
                'tax_id' => LegacyValues::text($row['tax'], 60),
                'status' => 'active',
                'max_users' => max(3, (int) ($userCounts[(string) $id] ?? 0)),
            ]);
            $company->forceFill(['legacy_id' => $id] + LegacyValues::timestamps($row['created'], $row['updated']))->save();
            $this->remember('company', $id, $company);
            $this->count('clients', 'imported');
        }
    }

    private function importBundles(): void
    {
        foreach ($this->source->rows('pro_pack') as $row) {
            $this->count('bundles', 'legacy');
            if ($this->mapped('pro_pack', $row['id'])) {
                $this->count('bundles', 'already');

                continue;
            }
            $companyId = $this->mapped('company', $row['company']);
            if (! $companyId) {
                $this->skipForCompany('bundles', 'pro_pack', $row['id'], $row['company']);

                continue;
            }
            [$productIds, $unknown] = $this->productIds($row['products']);
            foreach ($unknown as $legacyProduct) {
                $this->problem('bundles', 'pro_pack', $row['id'], "Unknown product {$legacyProduct} left out of the package.");
            }
            $bundle = Bundle::create(['company_id' => $companyId, 'name' => Str::limit($row['name'] ?: 'Package '.$row['id'], 120, ''), 'is_active' => true]);
            $bundle->products()->sync($productIds);
            $this->remember('pro_pack', $row['id'], $bundle);
            $this->count('bundles', 'imported');
        }
    }

    private function importUsers(): void
    {
        foreach ($this->source->rows('users') as $row) {
            $this->count('client_users', 'legacy');
            if ($this->mapped('users', $row['id'])) {
                $this->count('client_users', 'already');

                continue;
            }
            $companyId = $this->mapped('company', $row['company']);
            if (! $companyId) {
                $this->skipForCompany('client_users', 'users', $row['id'], $row['company']);

                continue;
            }
            $email = LegacyValues::email($row['email']) ?? LegacyValues::email($row['username']);
            if (! $email) {
                $this->count('client_users', 'skipped');
                $this->problem('client_users', 'users', $row['id'], 'No valid email address ("'.Str::limit((string) $row['email'], 60).'"): user not imported.');

                continue;
            }
            if ($existing = ClientUser::withTrashed()->where('email', $email)->first()) {
                $this->map['users:'.$row['id']] = $existing->id;
                $this->count('client_users', 'already');
                if ($existing->company_id !== $companyId) {
                    $this->problem('client_users', 'users', $row['id'], "{$email} already belongs to another client: messages and orders are linked to that account.");
                }

                continue;
            }

            $user = new ClientUser([
                'company_id' => $companyId,
                'name' => Str::limit($row['full_name'] ?: ($row['username'] ?: $email), 250, ''),
                'email' => $email,
                'phone' => LegacyValues::text($row['phone'], 40),
                // Old passwords are not carried over (unsalted SHA-1 or plain text). The user sets one from the invitation.
                'password' => Hash::make(Str::random(48)),
                'is_active' => LegacyValues::active($row['active']),
            ]);
            $user->forceFill(['legacy_id' => (int) $row['id'], 'imported_at' => now()] + LegacyValues::timestamps($row['created'], $row['updated']))->save();
            $user->assignRole((string) $row['type'] === '1' ? 'Client Administrator' : 'Client Manager');
            $this->remember('users', $row['id'], $user);
            $this->count('client_users', 'imported');
        }
    }

    private function skipForCompany(string $entity, string $table, mixed $id, mixed $company): void
    {
        $this->count($entity, 'skipped');
        if (! in_array((int) $company, $this->skipCompanies, true)) {
            $this->problem($entity, $table, $id, "Belongs to client {$company}, which was not imported.");
        }
    }

    // ------------------------------------------------------------------ orders

    private function importOrders(): void
    {
        $packages = $this->source->all('packages');
        $registrations = $this->source->all('registerapplicant');
        $main = collect($this->source->all('reportmainstate'))->sortBy(fn ($r) => (int) $r['id'])->keyBy(fn ($r) => (string) $r['applicant'])->all();
        $statuses = collect($this->source->all('reportstatus'))->sortBy(fn ($r) => (int) $r['id'])->groupBy(fn ($r) => (string) $r['applicant'])
            ->map(fn ($rows) => $rows->keyBy(fn ($r) => (string) (int) $r['product']))->all();
        $bundles = collect($this->source->all('pro_pack'))->map(fn ($p) => ['id' => $p['id'], 'company' => (string) $p['company'], 'key' => $this->productKey($p['products'])]);

        foreach ($registrations as $r) {
            if ($r['token']) {
                $this->tokens[(string) $r['token']] = (string) $r['id'];
            }
        }

        $units = [];
        $registeredPackages = [];
        foreach ($registrations as $id => $r) {
            $units[] = ['key' => 'registerapplicant:'.$id, 'reg' => $r, 'package' => $packages[(string) $r['package']] ?? null];
            $registeredPackages[(string) $r['package']] = (string) $id;
        }
        foreach ($packages as $id => $p) {
            if (! isset($registeredPackages[(string) $id])) {
                $units[] = ['key' => 'packages:'.$id, 'reg' => null, 'package' => $p];
            }
        }
        $this->packageCases = $registeredPackages;

        foreach ($units as $unit) {
            $this->count('orders', 'legacy');
            try {
                $this->dry ? $this->importOrder($unit, $main, $statuses, $bundles) : DB::transaction(fn () => $this->importOrder($unit, $main, $statuses, $bundles));
            } catch (Throwable $e) {
                $this->cleanupCopies();
                [$table, $id] = explode(':', $unit['key']);
                $this->count('orders', 'skipped');
                $this->problem('orders', $table, $id, 'Could not be imported: '.Str::limit($e->getMessage(), 300));
            }
            $this->copied = [];
        }

        // Applicant information, consents, findings and documents for every imported case.
        $this->importEntries();
        $this->importConsents();
        $this->importFindings();
        $this->importVerifications();
        $this->importDocuments();
    }

    private function importOrder(array $unit, array $main, array $statuses, $bundles): void
    {
        [$table, $id] = explode(':', $unit['key']);
        $reg = $unit['reg'];
        $package = $unit['package'];

        if ($existing = $this->mapped($table, $id)) {
            $this->count('orders', 'already');
            if ($reg) {
                $order = Order::withTrashed()->with('searches.product')->find($existing);
                if ($order) {
                    $this->cases[(string) $id] = ['order' => $order, 'searches' => $order->searches->keyBy(fn ($s) => (string) $s->product->legacy_id)->all(), 'existing' => true];
                }
            }

            return;
        }

        $legacyCompany = $reg['company'] ?? $package['company'] ?? null;
        $company = ($companyId = $this->mapped('company', $legacyCompany)) ? Company::find($companyId) : null;
        if (! $company) {
            $this->skipForCompany('orders', $table, $id, $legacyCompany);

            return;
        }

        [$productIds, $unknown] = $this->productIds(($reg['products'] ?? '') ?: ($package['products'] ?? ''));
        foreach ($unknown as $legacyProduct) {
            $this->problem('searches', $table, $id, "Unknown product {$legacyProduct}: search not imported.");
        }
        if ($productIds === []) {
            $this->count('orders', 'skipped');
            $this->problem('orders', $table, $id, 'No searches ordered: not imported.');

            return;
        }

        $mainState = $reg ? ($main[(string) $reg['id']] ?? null) : null;
        $created = LegacyValues::date($package['created'] ?? null) ?? LegacyValues::date($reg['created'] ?? null) ?? CarbonImmutable::now();
        $status = match (strtoupper((string) ($mainState['state'] ?? ''))) {
            'COMPLETED' => 'completed', 'ONGOING' => 'ongoing', 'REQUESTED' => 'requested', default => 'invited',
        };
        $cancelled = $status === 'invited' && $created->lt(now()->subDays($this->staleDays));
        $requestedAt = $mainState ? LegacyValues::date($mainState['created']) : null;
        $completedAt = $status === 'completed' ? (LegacyValues::date($mainState['updated']) ?? $requestedAt) : null;
        $searchStates = $reg ? ($statuses[(string) $reg['id']] ?? collect()) : collect();
        $ongoingAt = in_array($status, ['ongoing', 'completed'], true)
            ? ($searchStates->map(fn ($s) => LegacyValues::date($s['updated']))->filter()->min() ?? $requestedAt) : null;

        // Applicant.
        [$first, $middle, $last] = $reg ? [$reg['first_name'], $reg['middle_name'], $reg['last_name']] : LegacyValues::splitName((string) ($package['name'] ?? ''));
        $ssn = LegacyValues::digits($reg['ssn'] ?? null);
        $applicant = new Applicant([
            'company_id' => $company->id,
            'first_name' => Str::limit($first ?: 'Unknown', 100, ''),
            'middle_name' => LegacyValues::text($middle, 100),
            'last_name' => Str::limit($last ?: '—', 100, ''),
            'email' => LegacyValues::email($reg['email'] ?? null) ?? LegacyValues::email($package['email'] ?? null) ?? '',
            'phone' => LegacyValues::text(($reg['phone'] ?? null) ?: ($package['phone'] ?? null), 40),
            'date_of_birth' => LegacyValues::birthDate($reg['birth'] ?? null),
            'id_country' => $ssn ? 'US' : null,
            'national_id_type' => $ssn ? (strlen($ssn) === 9 ? 'ssn' : 'national_id') : null,
            'national_id' => $ssn ? (strlen($ssn) === 9 ? substr($ssn, 0, 3).'-'.substr($ssn, 3, 2).'-'.substr($ssn, 5) : $ssn) : null,
        ]);
        $applicant->forceFill(LegacyValues::timestamps($created, $created))->save();
        if ($reg && $reg['birth'] && ! $applicant->date_of_birth) {
            $this->problem('orders', $table, $id, 'Date of birth "'.$reg['birth'].'" is not a real date: left empty.');
        }
        if ($ssn && strlen($ssn) !== 9) {
            $this->problem('orders', $table, $id, 'National ID is not a 9-digit SSN: kept as a national ID number.');
        }

        // Order.
        $productKey = implode(',', collect($productIds)->map(fn ($pid) => $this->productLegacyId($pid))->sort()->values()->all());
        $bundle = $bundles->first(fn ($b) => $b['company'] === (string) $legacyCompany && $b['key'] === $productKey);
        $createdBy = $this->mapped('users', $reg['user'] ?? $package['user'] ?? null);

        $order = new Order([
            'company_id' => $company->id,
            'applicant_id' => $applicant->id,
            'status' => $cancelled ? 'cancelled' : $status,
            'fill_mode' => 'applicant',
            'form_template_version_id' => $this->formVersionId($company),
            'bundle_id' => $bundle ? $this->mapped('pro_pack', $bundle['id']) : null,
            'submitted_at' => $requestedAt,
            'requested_at' => $requestedAt,
            'ongoing_at' => $ongoingAt,
            'completed_at' => $completedAt,
        ]);
        $order->forceFill([
            'reference' => $reg ? 'DAE-OLD-'.$reg['id'] : 'DAE-OLD-P'.$package['id'],
            'legacy_id' => $reg ? (int) $reg['id'] : null,
            'created_by_type' => $createdBy ? 'client_user' : null,
            'created_by_id' => $createdBy,
        ] + LegacyValues::timestamps($created, $completedAt ?? $created))->save();

        $this->history($order, $created, $requestedAt, $ongoingAt, $completedAt, $cancelled);

        // Searches.
        $searches = [];
        foreach ($productIds as $productId) {
            $legacyProduct = (string) $this->productLegacyId($productId);
            $state = $searchStates[$legacyProduct] ?? null;
            $searchStatus = match (strtoupper((string) ($state['state'] ?? ''))) {
                'COMPLETED' => 'completed', 'ONGOING' => 'ongoing', 'REQUESTED' => 'requested',
                default => $status === 'completed' ? 'completed' : 'requested',
            };
            if ($status === 'completed' && $searchStatus !== 'completed') {
                $this->problem('searches', 'reportstatus', $reg['id'] ?? null, "Case is completed but search {$legacyProduct} was ".strtolower($searchStatus).': marked completed.');
                $searchStatus = 'completed';
            }
            $search = new OrderSearch([
                'order_id' => $order->id, 'product_id' => $productId, 'status' => $searchStatus, 'quantity' => 1,
                // Work finished in the old system is not billed again; open searches are billed at today's prices.
                'unit_price' => $searchStatus === 'completed' ? null : $this->products[$legacyProduct]->priceFor($company),
                'billing_status' => $searchStatus === 'completed' ? 'migrated' : 'unbilled',
                'completed_at' => $searchStatus === 'completed' ? (LegacyValues::date($state['updated'] ?? null) ?? $completedAt) : null,
            ]);
            $search->forceFill(LegacyValues::timestamps($created, $created))->save();
            $searches[$legacyProduct] = $search;
            $this->count('searches', 'legacy');
            $this->count('searches', 'imported');
        }

        $this->remember($table, $id, $order);
        $this->remember($table.'_applicant', $id, $applicant);
        if ($reg) {
            $this->cases[(string) $reg['id']] = ['order' => $order, 'searches' => $searches, 'existing' => false];
        }
        if ($package) {
            $this->map['packages_order:'.$package['id']] = $order->id;
        }
        $this->count('orders', 'imported');
        if ($cancelled) {
            $this->problem('orders', $table, $id, "Applicant never submitted the form (link sent {$created->appDate()}): imported as cancelled.");
        }
    }

    private function history(Order $order, CarbonImmutable $created, ?CarbonImmutable $requested, ?CarbonImmutable $ongoing, ?CarbonImmutable $completed, bool $cancelled): void
    {
        $rows = [['from' => null, 'to' => 'invited', 'at' => $created]];
        if ($requested) {
            $rows[] = ['from' => 'invited', 'to' => 'requested', 'at' => $requested];
        }
        if ($ongoing) {
            $rows[] = ['from' => 'requested', 'to' => 'ongoing', 'at' => $ongoing];
        }
        if ($completed) {
            $rows[] = ['from' => 'ongoing', 'to' => 'completed', 'at' => $completed];
        }
        if ($cancelled) {
            $rows[] = ['from' => 'invited', 'to' => 'cancelled', 'at' => now()];
        }
        DB::table('order_status_history')->insert(array_map(fn ($r) => [
            'order_id' => $order->id, 'from' => $r['from'], 'to' => $r['to'], 'reason' => 'Imported from the previous system', 'created_at' => $r['at'],
        ], $rows));
    }

    // ------------------------------------------------------------------ applicant information

    private function importEntries(): void
    {
        foreach (LegacySchema::ENTRY_TABLES as $table => $section) {
            foreach ($this->source->rows($table) as $row) {
                $this->count('applicant_information', 'legacy');
                if ($this->mapped($table, $row['id'])) {
                    $this->count('applicant_information', 'already');

                    continue;
                }
                $case = $this->caseFor($row['applicant'], 'applicant_information', $table, $row['id']);
                if (! $case) {
                    continue;
                }
                $data = LegacyValues::entry($section, $row);
                if ($data === null) {
                    $this->count('applicant_information', 'skipped');

                    continue;
                }
                $entry = new ApplicantEntry(['order_id' => $case['order']->id, 'section_key' => $section, 'data' => $data, 'original_data' => $data, 'sort' => (int) $row['id']]);
                $entry->forceFill(LegacyValues::timestamps($row['created'] ?? null, $row['created'] ?? null))->save();
                $this->remember($table, $row['id'], $entry);
                $this->count('applicant_information', 'imported');
            }
        }
    }

    /** The imported case for a legacy applicant reference (numeric id or old link token). */
    private function caseFor(mixed $legacyApplicant, string $entity, string $table, mixed $id, bool $quiet = false): ?array
    {
        $key = (string) $legacyApplicant;
        $applicantId = ctype_digit($key) ? $key : ($this->tokens[$key] ?? null);
        $case = $applicantId !== null ? ($this->cases[$applicantId] ?? null) : null;
        if (! $case) {
            $this->count($entity, 'skipped');
            if (! $quiet) {
                $this->problem($entity, $table, $id, "Belongs to applicant {$key}, whose order was not imported.");
            }

            return null;
        }
        if ($case['existing']) {
            $this->count($entity, 'already');

            return null;
        }

        return $case;
    }

    // ------------------------------------------------------------------ consents and signatures

    private function importConsents(): void
    {
        $version = ConsentDocumentVersion::whereHas('document', fn ($q) => $q->where('key', 'legacy_authorization'))->first();
        if (! $version) {
            throw new RuntimeException('The "Authorization signed in the previous system" consent text is missing. Update the database first.');
        }
        $copies = [];
        foreach ($this->source->rows('sendemail') as $row) {
            $copies[(string) ($this->tokens[(string) $row['applicant']] ?? $row['applicant'])] = LegacyValues::yes($row['california']) || LegacyValues::yes($row['minnesota']);
        }

        $done = [];
        foreach ($this->source->rows('applicantsign') as $row) {
            $this->count('consents', 'legacy');
            $case = $this->caseFor($row['applicant'], 'consents', 'applicantsign', $row['id']);
            if (! $case) {
                continue;
            }
            $orderId = $case['order']->id;
            if (isset($done[$orderId])) {
                $this->count('consents', 'skipped'); // a later duplicate (back button / refresh in the old form)

                continue;
            }
            $signature = $row['file'] ? $this->copyFile($case['order'], $row['file'], 'signature', 'consents', 'applicantsign', $row['id']) : null;
            $legacyApplicant = (string) $case['order']->legacy_id;
            $consentId = DB::table('applicant_consents')->insertGetId([
                'order_id' => $orderId, 'page_key' => 'legacy_authorization', 'consent_document_version_id' => $version->id,
                'text_sha256' => hash('sha256', $version->body),
                'typed_name' => LegacyValues::text($row['typed_name'] === '0' ? null : $row['typed_name'], 255),
                'copy_requested' => $copies[$legacyApplicant] ?? false,
                'signature_document_id' => $signature?->id,
                'signed_at' => LegacyValues::date($row['created']) ?? $case['order']->created_at,
                'ip_address' => LegacyValues::text($row['ip'], 45),
            ]);
            LegacyImportMap::create(['legacy_import_id' => $this->run->id, 'legacy_table' => 'applicantsign', 'legacy_key' => (string) $row['id'], 'model_type' => 'applicant_consent', 'model_id' => $consentId]);
            $done[$orderId] = true;
            $this->count('consents', 'imported');
        }
    }

    // ------------------------------------------------------------------ findings

    private function importFindings(): void
    {
        foreach (LegacySchema::RESULT_TABLES as $table => $fixedProduct) {
            $latest = [];
            foreach ($this->source->rows($table) as $row) {
                $this->count('findings', 'legacy');
                $legacyProduct = $fixedProduct ?? (int) $row['product'];
                $key = $row['applicant'].'|'.$legacyProduct;
                if (isset($latest[$key])) {
                    $this->count('findings', 'skipped'); // the old pages inserted a new row on every save; the latest wins
                }
                $latest[$key] = $row + ['legacy_product' => $legacyProduct];
            }
            foreach ($latest as $row) {
                $case = $this->caseFor($row['applicant'], 'findings', $table, $row['id']);
                if (! $case) {
                    continue;
                }
                $search = $case['searches'][(string) $row['legacy_product']] ?? null;
                if (! $search) {
                    $this->count('findings', 'skipped');
                    $this->problem('findings', $table, $row['id'], "Findings for product {$row['legacy_product']}, which was not ordered for applicant {$row['applicant']}: not imported.");

                    continue;
                }
                $product = $search->product;
                $recordFound = LegacyValues::recordFound($row['record']);
                if ($recordFound === null) {
                    $this->problem('findings', $table, $row['id'], 'Record found value "'.Str::limit((string) $row['record'], 40).'" is not YES or NO: left unanswered.');
                }
                $data = $product->category === 'drug'
                    ? ['result' => $recordFound === null ? null : ($recordFound ? 'Positive' : 'Negative'), 'positive' => LegacyValues::yesNo($recordFound), 'details' => $row['description'] ?: null, 'comment' => $row['comment'] ?: null]
                    : ['record_found' => LegacyValues::yesNo($recordFound), 'details' => $row['description'] ?: null, 'comment' => $row['comment'] ?: null];
                $this->saveResult($search, null, $data, (bool) $recordFound, $row, $table, 'findings');
            }
        }
    }

    private function importVerifications(): void
    {
        foreach (LegacySchema::VERIFICATION_TABLES as $table => [$legacyProduct, $entryTable, $section]) {
            foreach ($this->source->rows($table) as $row) {
                $this->count('verifications', 'legacy');
                $case = $this->caseFor($row['applicant'], 'verifications', $table, $row['id']);
                if (! $case) {
                    continue;
                }
                $search = $case['searches'][(string) $legacyProduct] ?? null;
                $entryId = $this->mapped($entryTable, $row['entry']);
                if (! $search || ! $entryId) {
                    $this->count('verifications', 'skipped');
                    $this->problem('verifications', $table, $row['id'], ! $search ? "Search {$legacyProduct} was not ordered for this applicant." : "The {$section} entry it verifies ({$row['entry']}) was not found.");

                    continue;
                }
                $data = LegacyValues::verification($table, $row);
                $this->saveResult($search, $entryId, $data, ($data['discrepancy'] ?? 'no') === 'yes', $row, $table, 'verifications');
            }
        }
    }

    private function saveResult(OrderSearch $search, ?int $entryId, array $data, bool $recordFound, array $row, string $table, string $entity): void
    {
        if ($this->mapped($table, $row['id'])) {
            $this->count($entity, 'already');

            return;
        }
        $fields = $search->product->resultFields;
        $data = array_intersect_key($data, $fields->keyBy('key')->all());
        $final = $search->status === 'completed';
        $when = LegacyValues::date($row['updated'] ?? $row['created'] ?? null) ?? $search->completed_at ?? now();
        $result = new SearchResult([
            'order_search_id' => $search->id, 'applicant_entry_id' => $entryId, 'data' => $data,
            'labels' => $fields->mapWithKeys(fn ($f) => [$f->key => $f->label])->all(),
            'record_found' => $recordFound, 'state' => $final ? 'final' : 'draft', 'finalised_at' => $final ? $when : null,
        ]);
        $result->forceFill(LegacyValues::timestamps($row['created'] ?? null, $row['updated'] ?? null))->save();
        if ($recordFound && ! $search->record_found) {
            $search->forceFill(['record_found' => true])->saveQuietly();
        }
        $this->remember($table, $row['id'], $result);
        $this->count($entity, 'imported');
    }

    // ------------------------------------------------------------------ documents

    private function importDocuments(): void
    {
        $sources = [
            'applicantdocs' => fn ($r) => ['applicant_id', null],
            'up_docs' => fn ($r) => ['internal', $r['description'] ?: null],
            'downloadreport' => fn ($r) => ['report_upload', 'Report (previous system)'],
        ];
        foreach ($sources as $table => $describe) {
            foreach ($this->source->rows($table) as $row) {
                $this->count('documents', 'legacy');
                if ($this->mapped($table, $row['id'])) {
                    $this->count('documents', 'already');

                    continue;
                }
                $case = $this->caseFor($row['applicant'], 'documents', $table, $row['id']);
                if (! $case) {
                    continue;
                }
                [$category, $name] = $describe($row);
                $document = $this->copyFile($case['order'], (string) $row['file'], $category, 'documents', $table, $row['id'], $name);
                if ($document) {
                    $this->remember($table, $row['id'], $document);
                    $this->count('documents', 'imported');
                }
            }
        }
    }

    /** Copy a legacy upload into private storage. Test runs only check that the file exists. */
    private function copyFile(Order $order, string $file, string $category, string $entity, string $table, mixed $id, ?string $name = null): ?Document
    {
        $file = basename(str_replace('\\', '/', $file)); // never follow paths out of the upload folder
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($file === '' || ! in_array($extension, self::SAFE_EXTENSIONS, true)) {
            $this->count($entity, 'skipped');
            $this->problem($entity, $table, $id, 'File "'.Str::limit($file, 80).'" is not an allowed document type: not imported.');

            return null;
        }
        if (! $this->filesDir) {
            $this->count($entity, 'skipped');
            $this->problem($entity, $table, $id, 'No upload folder given: file "'.Str::limit($file, 80).'" not copied.');

            return null;
        }
        $sourcePath = $this->filesDir.DIRECTORY_SEPARATOR.$file;
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            $this->count($entity, 'skipped');
            $this->problem($entity, $table, $id, 'File "'.Str::limit($file, 80).'" is missing from the upload folder.');

            return null;
        }

        $path = 'order/'.$order->uuid.'/'.Str::random(40).'.'.$extension;
        if (! $this->dry) {
            Storage::disk('local')->put($path, fopen($sourcePath, 'rb'));
            $this->copied[] = $path;
        }

        $document = new Document([
            'owner_type' => 'order', 'owner_id' => $order->id, 'category' => $category, 'disk' => 'local', 'path' => $path,
            'original_name' => Str::limit($name ? $name.'.'.$extension : preg_replace('/^\d{9,}_/', '', $file), 250, ''),
            'mime' => (function_exists('mime_content_type') ? @mime_content_type($sourcePath) : null) ?: 'application/octet-stream',
            'size' => (int) filesize($sourcePath), 'sha256' => hash_file('sha256', $sourcePath),
        ]);
        $document->forceFill(LegacyValues::timestamps(filemtime($sourcePath) ?: null, null))->save();

        return $document;
    }

    private function cleanupCopies(): void
    {
        foreach ($this->copied as $path) {
            Storage::disk('local')->delete($path);
        }
        $this->copied = [];
    }

    // ------------------------------------------------------------------ fees and messages

    private function importFees(): void
    {
        foreach ($this->source->rows('thirpartyfees') as $row) {
            $this->count('fees', 'legacy');
            if ($this->mapped('thirpartyfees', $row['id'])) {
                $this->count('fees', 'already');

                continue;
            }
            $case = $this->caseFor($row['applicant'], 'fees', 'thirpartyfees', $row['id']);
            if (! $case) {
                continue;
            }
            $search = $case['searches'][(string) (int) $row['product']] ?? null;
            $amount = LegacyValues::money($row['amount']);
            if (! $search || $amount === null) {
                $this->count('fees', 'skipped');
                $this->problem('fees', 'thirpartyfees', $row['id'], ! $search ? "Fee for product {$row['product']}, which was not ordered." : 'Amount "'.$row['amount'].'" is not a number.');

                continue;
            }
            $search->forceFill(['third_party_fee' => $amount, 'third_party_note' => 'Imported from the previous system'])->save();
            $this->remember('thirpartyfees', $row['id'], $search);
            $this->count('fees', 'imported');
        }
    }

    private function importMessages(): void
    {
        foreach ($this->source->rows('discuss') as $row) {
            $this->count('messages', 'legacy');
            if (trim((string) $row['text']) === '') {
                $this->count('messages', 'skipped');

                continue;
            }
            if ($this->mapped('discuss', $row['id'])) {
                $this->count('messages', 'already');

                continue;
            }
            $orderId = $this->map['packages_order:'.$row['package']] ?? null;
            $case = isset($this->packageCases[(string) $row['package']]) ? ($this->cases[$this->packageCases[(string) $row['package']]] ?? null) : null;
            if (($case['existing'] ?? false) === true) {
                $this->count('messages', 'already');

                continue;
            }
            $authorId = $this->mapped('users', $row['user']) ?? $this->mapped('users', $row['company']);
            if (! $orderId || ! $authorId) {
                $this->count('messages', 'skipped');
                $this->problem('messages', 'discuss', $row['id'], ! $orderId ? "Request {$row['package']} was not imported." : 'The client user who wrote it was not imported.');

                continue;
            }
            $message = new OrderMessage(['order_id' => $orderId, 'author_type' => 'client_user', 'author_id' => $authorId, 'body' => Str::limit($row['text'], 5000, '')]);
            $when = LegacyValues::date($row['created']) ?? now();
            $message->forceFill(['read_by_client_at' => $when, 'read_by_staff_at' => $when] + LegacyValues::timestamps($when, $when))->save();
            $this->remember('discuss', $row['id'], $message);
            $this->count('messages', 'imported');
        }
    }

    // ------------------------------------------------------------------ report

    /** Up to ten imported cases compared side by side with the legacy data. */
    private function spotChecks(): void
    {
        $new = collect($this->cases)->reject(fn ($c) => $c['existing']);
        if ($new->isEmpty()) {
            return;
        }
        $step = max(1, intdiv($new->count(), 10));
        $registrations = $this->source->all('registerapplicant');
        foreach ($new->keys()->filter(fn ($k, $i) => $i % $step === 0)->take(10) as $legacyId) {
            $order = $this->cases[$legacyId]['order']->fresh(['applicant', 'searches']);
            $reg = $registrations[(string) $legacyId] ?? [];
            [$productIds] = $this->productIds($reg['products'] ?? '');
            $this->spot[] = [
                'legacy_id' => (string) $legacyId,
                'reference' => $order->reference,
                'legacy_name' => trim(($reg['first_name'] ?? '').' '.($reg['last_name'] ?? '')),
                'new_name' => $order->applicant->fullName(),
                'legacy_searches' => count($productIds),
                'new_searches' => $order->searches->count(),
                'status' => $order->status,
                'findings' => SearchResult::whereIn('order_search_id', $order->searches->pluck('id'))->count(),
                'entries' => $order->entries()->count(),
                'ssn_matches' => LegacyValues::digits($reg['ssn'] ?? null) === LegacyValues::digits($order->applicant->national_id),
            ];
        }
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0: list<int>, 1: list<string>} new product ids and unknown legacy ids */
    private function productIds(?string $csv): array
    {
        $ids = [];
        $unknown = [];
        foreach (array_unique(array_filter(array_map('trim', explode(',', (string) $csv)), fn ($v) => $v !== '')) as $legacy) {
            $product = $this->products[(int) $legacy] ?? null;
            $product ? $ids[] = $product->id : $unknown[] = $legacy;
        }

        return [array_values(array_unique($ids)), $unknown];
    }

    private function productKey(?string $csv): string
    {
        return collect(explode(',', (string) $csv))->map(fn ($v) => (int) trim($v))->filter()->unique()->sort()->values()->implode(',');
    }

    private function productLegacyId(int $productId): ?int
    {
        foreach ($this->products as $legacyId => $product) {
            if ($product->id === $productId) {
                return (int) $legacyId;
            }
        }

        return null;
    }

    private array $formVersions = [];

    private function formVersionId(Company $company): int
    {
        return $this->formVersions[$company->id] ??= app(OrderPlacement::class)->formVersionFor($company)->id;
    }

    // ------------------------------------------------------------------ rollback

    /** Why this import cannot be rolled back, or null. */
    public static function rollbackBlocker(LegacyImport $run): ?string
    {
        if ($run->isDryRun() || $run->status !== 'finished') {
            return 'Only a finished import can be rolled back.';
        }
        $orders = LegacyImportMap::where('legacy_import_id', $run->id)->where('model_type', 'order')->pluck('model_id');
        $mapped = fn (string $type) => LegacyImportMap::where('legacy_import_id', $run->id)->where('model_type', $type)->select('model_id');
        $searches = OrderSearch::withTrashed()->whereIn('order_id', $orders)->select('id');

        // Anything added or changed in the new system after the import finished.
        $since = $run->finished_at;
        $newWork = SearchResult::withTrashed()->whereIn('order_search_id', $searches)->where(fn ($q) => $q->whereNotIn('id', $mapped('search_result'))->orWhere('updated_at', '>', $since))->count()
            + OrderMessage::whereIn('order_id', $orders)->where(fn ($q) => $q->whereNotIn('id', $mapped('order_message'))->orWhere('created_at', '>', $since))->count()
            + ApplicantEntry::withTrashed()->whereIn('order_id', $orders)->where('updated_at', '>', $since)->count()
            + DB::table('order_status_history')->whereIn('order_id', $orders)->where('created_at', '>', $since)->where('reason', '!=', 'Imported from the previous system')->count()
            + DB::table('invoice_lines')->whereIn('order_id', $orders)->count();

        return $newWork ? "{$newWork} findings, messages, applicant details, status changes or invoice lines were added to imported orders after the import. Rolling back would delete them, so it is blocked." : null;
    }

    /** Delete everything an import created. */
    public static function rollback(LegacyImport $run, ?StaffUser $by = null): void
    {
        if ($blocker = static::rollbackBlocker($run)) {
            throw new RuntimeException($blocker);
        }
        $files = [];
        Audit::withoutAuditing(function () use ($run, &$files) {
            DB::transaction(function () use ($run, &$files) {
                $ids = fn (string $type) => LegacyImportMap::where('legacy_import_id', $run->id)->where('model_type', $type)->pluck('model_id');
                $orders = $ids('order');
                $files = Document::withTrashed()->whereIn('id', $ids('document'))->orWhere(fn ($q) => $q->where('owner_type', 'order')->whereIn('owner_id', $orders))->pluck('path')->all();

                DB::table('applicant_consents')->whereIn('order_id', $orders)->delete();
                DB::table('documents')->where('owner_type', 'order')->whereIn('owner_id', $orders)->delete();
                $searchIds = DB::table('order_searches')->whereIn('order_id', $orders)->pluck('id');
                DB::table('search_results')->whereIn('order_search_id', $searchIds)->delete();
                DB::table('applicant_entries')->whereIn('order_id', $orders)->delete();
                DB::table('order_messages')->whereIn('order_id', $orders)->delete();
                DB::table('order_status_history')->whereIn('order_id', $orders)->delete();
                DB::table('order_searches')->whereIn('order_id', $orders)->delete();
                DB::table('orders')->whereIn('id', $orders)->delete();
                DB::table('applicants')->whereIn('id', $ids('applicant'))->delete();

                $users = $ids('client_user');
                DB::table('model_has_roles')->where('model_type', 'client_user')->whereIn('model_id', $users)->delete();
                DB::table('client_users')->whereIn('id', $users)->delete();
                $bundles = $ids('bundle');
                DB::table('bundle_product')->whereIn('bundle_id', $bundles)->delete();
                DB::table('bundles')->whereIn('id', $bundles)->delete();
                DB::table('companies')->whereIn('id', $ids('company'))->delete();

                LegacyImportMap::where('legacy_import_id', $run->id)->delete();
                $run->update(['status' => 'rolled_back', 'rolled_back_at' => now()]);
            });
        });
        foreach ($files as $path) {
            Storage::disk('local')->delete($path);
        }
        Audit::event('legacy_import_rolled_back', null, ['run' => $run->id], actor: $by);
    }
}
