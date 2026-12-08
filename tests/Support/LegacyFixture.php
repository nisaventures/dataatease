<?php

namespace Tests\Support;

use App\Services\Legacy\LegacySchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A small copy of the legacy database for tests and demos: the real column
 * order (as written by the old code) with sample rows covering the awkward
 * cases (duplicate result rows, bad dates, unknown product, unsafe file,
 * missing file, stale requests, link tokens instead of applicant ids).
 */
class LegacyFixture
{
    public static function build(string $connection = 'legacy', ?string $filesDir = null): void
    {
        $schema = Schema::connection($connection);
        foreach (['company', 'users', 'pro_pack', 'packages', 'registerapplicant', 'reportmainstate', 'reportstatus', 'applicationcurrentaddress',
            'applicationpreviousaddress', 'applicantexp', 'applicantreferences', 'applicantsign', 'applicantdocs', 'downloadreport', 'discuss',
            'thirpartyfees', 'sendemail', 'employment_ref', 'oig_ref', 'sam_ref', 'ofac_ref', 'ccy_ref', 'medl_ref'] as $table) {
            $schema->dropIfExists($table);
            $schema->create($table, function (Blueprint $t) use ($table) {
                foreach (LegacySchema::columns($table) as $i => $column) {
                    $i === 0 ? $t->increments('c_'.$column) : $t->text('c_'.$column)->nullable();
                }
            });
        }

        $now = now()->format('Y-m-d H:i:s');
        $recent = now()->subDays(3)->format('Y-m-d H:i:s');
        $rows = [
            'company' => [
                [1, 'Data At Ease', '0', 'info@dataatease.com', 'USA', '33880', 'samar.jpg', 'TAX', '1', '0', '2022-01-01 10:00:00', '2022-01-01 10:00:00'],
                [2, 'Integrated Resources', '7325550100', 'hr@integrated.test', '4 Main St, Edison NJ', '08837', 'samar.jpg', '12-345', '1', '0', '2022-02-01 10:00:00', '2022-02-01 10:00:00'],
                [11, 'Test Company', '0', 'test@test.test', 'USA', '0', 'samar.jpg', '0', '1', '0', '2022-03-01 10:00:00', '2022-03-01 10:00:00'],
            ],
            'users' => [
                [1, 'iradmin', sha1('old-password'), 'Irene Admin', '7325550101', 'Irene@Integrated.test', '2', '1', '2022-02-02 09:00:00', '2022-02-02 09:00:00', '1'],
                [2, 'irmanager', 'plain', 'Ian Manager', '', 'ian@integrated.test', '2', '2', '2022-02-03 09:00:00', '2022-02-03 09:00:00', 'Active'],
                [3, 'nomail', 'x', 'No Mail', '', 'not-an-email', '2', '2', '2022-02-04 09:00:00', '2022-02-04 09:00:00', '1'],
                [4, 'tester', 'x', 'Test User', '', 'tester@test.test', '11', '1', '2022-03-02 09:00:00', '2022-03-02 09:00:00', '1'],
            ],
            'pro_pack' => [[1, 'Healthcare pack', '5,6,8', '2', '2022-02-05 09:00:00', '2022-02-05 09:00:00']],
            'packages' => [
                [1, 'Jamie Rivera', 'jamie@example.com', '4045550101', '2', '1', '5,6,8', 'Active', '2025-03-01 09:00:00', '2025-03-01 09:00:00'],
                [2, 'Priya Shah', 'priya@example.com', '4045550102', '2', '2', '3,18', 'Active', '2025-03-02 09:00:00', '2025-03-02 09:00:00'],
                [3, 'Old Never Started', 'old@example.com', '', '2', '1', '5', 'Active', '2024-01-05 09:00:00', '2024-01-05 09:00:00'],
                [4, 'New Not Started', 'new@example.com', '', '2', '1', '5', 'Active', $recent, $recent],
                [5, 'Test Person', 'tp@example.com', '', '11', '4', '5', 'Active', '2025-01-01 09:00:00', '2025-01-01 09:00:00'],
                [6, 'Unknown Product', 'up@example.com', '', '2', '1', '4,5', 'Active', '2025-03-04 09:00:00', '2025-03-04 09:00:00'],
            ],
            'registerapplicant' => [
                [101, 'Jamie', 'Lee', 'Rivera', '1990-04-12', '4045550101', 'jamie@example.com', '123456789', '1', '5,6,8', '2', '1', sha1('1'), '2025-03-01 10:00:00', '2025-03-01 10:00:00'],
                [102, 'Priya', '', 'Shah', '1970-01-01', '4045550102', 'priya@example.com', '987-65-4321', '2', '3,18', '2', '2', sha1('2'), '2025-03-02 10:00:00', '2025-03-02 10:00:00'],
                [106, 'Una', '', 'Known', '1985-07-01', '', 'up@example.com', '', '6', '4,5', '2', '1', sha1('6'), '2025-03-04 10:00:00', '2025-03-04 10:00:00'],
                [105, 'Test', '', 'Person', '1980-01-01', '', 'tp@example.com', '111223333', '5', '5', '11', '4', sha1('5'), '2025-01-01 10:00:00', '2025-01-01 10:00:00'],
            ],
            'reportmainstate' => [
                [1, '1', '2', '101', 'COMPLETED', '1', '2025-03-03 10:00:00', '2025-03-06 15:00:00'],
                [2, '2', '2', '102', 'ONGOING', '2', '2025-03-03 11:00:00', '2025-03-04 11:00:00'],
            ],
            'reportstatus' => [
                [1, '101', '1', '2', '5', 'COMPLETED', '2025-03-03 10:00:00', '2025-03-05 10:00:00'],
                [2, '101', '1', '2', '6', 'COMPLETED', '2025-03-03 10:00:00', '2025-03-05 11:00:00'],
                [3, '101', '1', '2', '8', 'COMPLETED', '2025-03-03 10:00:00', '2025-03-05 12:00:00'],
                [4, '102', '2', '2', '3', 'ONGOING', '2025-03-03 11:00:00', '2025-03-04 11:00:00'],
                [5, '102', '2', '2', '18', 'COMPLETED', '2025-03-03 11:00:00', '2025-03-04 12:00:00'],
            ],
            'applicationcurrentaddress' => [[1, '101', '12 Peachtree St', 'Apt 4', '30303', 'Atlanta', 'Georgia', 'USA', '2025-03-01 10:05:00']],
            'applicationpreviousaddress' => [[1, '102', '9 Elm Rd', '', '08837', 'Edison', 'NJ', 'USA', '2025-03-02 10:05:00']],
            'applicantexp' => [[501, '102', 'Acme Corp', 'No', 'March', '2019', 'January', '1975', '1 Acme Way', 'Edison', '08837', 'New Jersey', 'USA', 'Nurse', 'No', 'No', '', 'Yes', '2025-03-02 10:10:00', '3']],
            'applicantreferences' => [],
            'applicantsign' => [[1, '203.0.113.9', sha1('1'), 'sig_101.png', 'Jamie L Rivera', '2025-03-01 10:02:00', '2025-03-01 10:02:00']],
            'applicantdocs' => [
                [1, '101', '1740000000_id_101.jpg', '2025-03-01 10:20:00'],
                [2, '101', 'evil.php', '2025-03-01 10:21:00'],
                [3, '102', 'missing.png', '2025-03-02 10:20:00'],
            ],
            'downloadreport' => [[1, '101', 'report_101.pdf', '2025-03-06 15:00:00']],
            'discuss' => [[1, '1', '2', '1', 'Please rush this one.', '2025-03-01 09:00:00', '2025-03-01 09:00:00'], [2, '2', '2', '2', '', '2025-03-02 09:00:00', '2025-03-02 09:00:00']],
            'thirpartyfees' => [[1, '2', '102', '18', '2', '$12.50', '2025-03-04 12:00:00', '2025-03-04 12:00:00']],
            'sendemail' => [[1, sha1('1'), '101', 'yes', '', '2025-03-01 10:03:00', '2025-03-01 10:03:00']],
            'employment_ref' => [[1, '501', '102', 'YES', 'HR Manager (Jane Doe)', 'March 2019', 'Present', 'Nurse', 'Phone', 'Confirmed by HR', '2025-03-04 11:30:00', '2025-03-04 11:30:00']],
            'oig_ref' => [
                [1, '101', '1', 'YES', 'Wrong entry', '', '2025-03-05 09:00:00', '2025-03-05 09:00:00', '5'],
                [2, '101', '1', 'NO', 'NO RECORD FOUND', 'Searched LEIE', '2025-03-05 10:00:00', '2025-03-05 10:00:00', '5'],
            ],
            'sam_ref' => [[1, '101', '1', 'YES', 'Match: debarred 2019', 'Confirmed by SSN', '2025-03-05 11:00:00', '2025-03-05 11:00:00', '6']],
            'ofac_ref' => [[1, '101', '1', 'maybe', '', '', '2025-03-05 12:00:00', '2025-03-05 12:00:00', '8']],
            'ccy_ref' => [[1, '102', '2', 'NO', 'No records in Middlesex County', '', '2025-03-04 12:00:00', '2025-03-04 12:00:00', '18']],
            'medl_ref' => [[1, '101', '1', 'NO', 'MEDL clear', '', '2025-03-05 13:00:00', '2025-03-05 13:00:00', '5']],
        ];

        foreach ($rows as $table => $list) {
            $columns = array_map(fn ($c) => 'c_'.$c, LegacySchema::columns($table));
            foreach ($list as $row) {
                DB::connection($connection)->table($table)->insert(array_combine($columns, $row));
            }
        }

        if ($filesDir) {
            @mkdir($filesDir, 0775, true);
            file_put_contents($filesDir.'/sig_101.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
            file_put_contents($filesDir.'/1740000000_id_101.jpg', 'fake-jpeg-bytes');
            file_put_contents($filesDir.'/report_101.pdf', "%PDF-1.4\n% sample\n");
            file_put_contents($filesDir.'/evil.php', '<?php echo "no";');
        }
    }
}
