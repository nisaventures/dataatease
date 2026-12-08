<?php

namespace App\Services\Legacy;

/**
 * Column layout of the legacy Data At Ease tables.
 *
 * The old code inserts rows without naming columns ("insert into t values
 * (...)"), so the order of the values in those statements is the order of
 * the columns. The names below are ours; rows are read by position. A table
 * whose column count is lower than listed is reported and skipped; extra
 * trailing columns are ignored and reported.
 */
final class LegacySchema
{
    public const TABLES = [
        'company' => ['id', 'name', 'phone', 'email', 'address', 'zip', 'logo', 'tax', 'total_users', 'uid', 'created', 'updated'],
        'users' => ['id', 'username', 'password', 'full_name', 'phone', 'email', 'company', 'type', 'created', 'updated', 'active'],
        'pro_pack' => ['id', 'name', 'products', 'company', 'created', 'updated'],
        'packages' => ['id', 'name', 'email', 'phone', 'company', 'user', 'products', 'status', 'created', 'updated'],
        'registerapplicant' => ['id', 'first_name', 'middle_name', 'last_name', 'birth', 'phone', 'email', 'ssn', 'package', 'products', 'company', 'user', 'token', 'created', 'status'],
        'reportmainstate' => ['id', 'user', 'company', 'applicant', 'state', 'package', 'created', 'updated'],
        'reportstatus' => ['id', 'applicant', 'user', 'company', 'product', 'state', 'created', 'updated'],
        'applicationcurrentaddress' => ['id', 'applicant', 'line1', 'line2', 'zip', 'city', 'state', 'country', 'created'],
        'applicationpreviousaddress' => ['id', 'applicant', 'line1', 'line2', 'zip', 'city', 'state', 'country', 'created'],
        'education' => ['id', 'applicant', 'type', 'obtained_in_us', 'institute', 'degree', 'start_month', 'start_year', 'end_month', 'end_year', 'grad_month', 'grad_year', 'city', 'state', 'zip', 'certificate', 'major', 'minor', 'product'],
        'applicantexp' => ['id', 'applicant', 'employer', 'franchise', 'start_month', 'start_year', 'end_month', 'end_year', 'address', 'city', 'zip', 'state', 'country', 'position', 'temporary', 'military', 'reason', 'may_contact', 'created', 'product'],
        'applicantreferences' => ['id', 'applicant', 'name', 'relationship', 'phone', 'email', 'where_worked', 'created', 'product'],
        'pro_licence' => ['id', 'applicant', 'has_licence', 'number', 'licence_type', 'state', 'agency', 'profession', 'created', 'updated', 'product'],
        'pro_mvr' => ['id', 'applicant', 'number', 'state', 'created', 'updated', 'product'],
        'applicantsign' => ['id', 'ip', 'applicant', 'file', 'typed_name', 'created', 'updated'],
        'applicantdocs' => ['id', 'applicant', 'file', 'created'],
        'up_docs' => ['id', 'applicant', 'description', 'file', 'created'],
        'downloadreport' => ['id', 'applicant', 'file', 'created'],
        'discuss' => ['id', 'package', 'company', 'user', 'text', 'created', 'updated'],
        'thirpartyfees' => ['id', 'package', 'applicant', 'product', 'company', 'amount', 'created', 'updated'],
        'sendemail' => ['id', 'link', 'applicant', 'california', 'minnesota', 'created', 'updated'],
        // Per-entry verifications (references, education, employment, licences).
        'professional_ref' => ['id', 'entry', 'applicant', 'verified', 'verified_by', 'verified_on', 'title', 'works_at', 'known_for', 'responsibilities', 'attendance', 'on_time', 'improve', 'strengths', 'nature', 'stress', 'discipline', 'promote', 'leaving', 'rehire', 'comment', 'user', 'company', 'created'],
        'education_ref' => ['id', 'entry', 'applicant', 'attended', 'graduation_date', 'graduation_verified', 'degree_type', 'major', 'method', 'comment', 'created', 'updated'],
        'employment_ref' => ['id', 'entry', 'applicant', 'was_employed', 'obtained_from', 'start', 'end', 'position', 'method', 'comment', 'created', 'updated'],
        'pro_licence_ref' => ['id', 'entry', 'applicant', 'verified', 'number', 'licence_type', 'state', 'agency', 'profession', 'comment', 'created', 'updated', 'owner', 'owner_address', 'issued', 'expires', 'licence_status'],
    ];

    /** Columns of every per-search result table. */
    public const RESULT_COLUMNS = ['id', 'applicant', 'package', 'record', 'description', 'comment', 'created', 'updated', 'product'];

    /**
     * Result table => legacy product id. null means "trust the row's product
     * column" (nso_ref holds both the national (7) and New York (55) registry).
     * Corrected known mismatches: medl.php wrote product 5 (should be 63),
     * sstunl.php wrote 10 (should be 61), statcrimunl.php wrote 39 (should be 62).
     */
    public const RESULT_TABLES = [
        'oig_ref' => 5, 'sam_ref' => 6, 'nso_ref' => null, 'ofac_ref' => 8, 'nyomig_ref' => 9, 'ssv_ref' => 10, 'sst_ref' => 11,
        'fdad_ref' => 12, 'gswl_ref' => 13, 'fmwl_ref' => 14, 'gtwl_ref' => 15, 'tel_ref' => 16, 'ccy_ref' => 18, 'scy_ref' => 19,
        'fcy_ref' => 20, 'fasis_ref' => 21, 'ncds_ref' => 22, 'deamw_ref' => 23, 'nwww_ref' => 24, 'ccivily_ref' => 25,
        'facislone_ref' => 26, 'facisltwo_ref' => 27, 'fcivily_ref' => 28, 'gbl_ref' => 29, 'udcdpl_ref' => 30, 'hdhhs_ref' => 31,
        'pro_mvr_ref' => 32, 'camc_ref' => 33, 'icv_ref' => 34, 'addhis_ref' => 35, 'patch_ref' => 36, 'pcah_ref' => 37,
        'councrimten' => 38, 'statcrimten' => 39, 'fedcrimten' => 40, 'civcrimten' => 41, 'civfedten' => 42, 'natcrimten' => 43,
        'councrimfive' => 44, 'fedcrimfive' => 45, 'statcrimfive' => 46, 'civfedunl' => 47, 'councrimunl' => 48, 'fedcrimunl' => 49,
        'civcoununl' => 50, 'natcrimunl' => 51, 'sstten' => 52, 'hss_ref' => 53, 'kcas_ref' => 54, 'fhfa_ref' => 56, 'eas_ref' => 57,
        'credit_ref' => 58, 'icars_ref' => 59, 'manadj_ref' => 60, 'sstunl' => 61, 'statcrimunl' => 62, 'medl_ref' => 63,
        'smsnmc' => 64, '5panel' => 65, '7panel' => 66, '9panel' => 67, '10panel' => 68,
    ];

    /** Verification table => [legacy product id, legacy entry table, new section]. */
    public const VERIFICATION_TABLES = [
        'professional_ref' => [1, 'applicantreferences', 'reference'],
        'education_ref' => [2, 'education', 'education'],
        'employment_ref' => [3, 'applicantexp', 'employment'],
        'pro_licence_ref' => [17, 'pro_licence', 'licence'],
    ];

    /** Applicant information tables => new section. */
    public const ENTRY_TABLES = [
        'applicationcurrentaddress' => 'address',
        'applicationpreviousaddress' => 'address_history',
        'education' => 'education',
        'applicantexp' => 'employment',
        'applicantreferences' => 'reference',
        'pro_licence' => 'licence',
        'pro_mvr' => 'driver_licence',
    ];

    /** @return list<string> */
    public static function columns(string $table): array
    {
        return self::TABLES[$table] ?? (isset(self::RESULT_TABLES[$table]) || array_key_exists($table, self::RESULT_TABLES) ? self::RESULT_COLUMNS : []);
    }

    /** Every table the import reads. */
    public static function all(): array
    {
        return array_merge(array_keys(self::TABLES), array_keys(self::RESULT_TABLES));
    }
}
