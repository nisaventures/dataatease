<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The applicant's signature page is called "Screening Authorization". Only
 * the page title changes (consent texts are untouched), so it is renamed in
 * every form version, including the ones orders in progress already use.
 */
return new class extends Migration
{
    private const OLD = 'Authorization and e-signature';

    private const NEW = 'Screening Authorization';

    public function up(): void
    {
        foreach (DB::table('form_template_versions')->get(['id', 'pages']) as $version) {
            $old = json_decode($version->pages, true) ?: [];
            $pages = array_map(function ($page) {
                if (($page['title'] ?? null) === self::OLD) {
                    $page['title'] = self::NEW;
                }

                return $page;
            }, $old);
            if ($pages !== $old) {
                DB::table('form_template_versions')->where('id', $version->id)->update(['pages' => json_encode($pages)]);
            }
        }
        DB::table('form_pages')->where('title', self::OLD)->update(['title' => self::NEW]);
    }

    public function down(): void
    {
        // Wording changes are not reversed.
    }
};
