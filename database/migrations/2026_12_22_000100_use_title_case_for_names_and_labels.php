<?php

use App\Support\Text;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * House style: names, titles and labels in Title Case ("Social Security
 * Number Verification", "ZIP / Postal Code"). Applies to product names,
 * result field labels, consent titles, form names and page titles (in every
 * form version: titles only, consent texts are untouched), category names
 * and staff template names. Only the capitalization changes, so running it
 * again changes nothing.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'products' => 'name',
        'product_result_fields' => 'label',
        'product_categories' => 'name',
        'consent_documents' => 'title',
        'form_templates' => 'name',
        'form_pages' => 'title',
        'result_templates' => 'title',
        'verification_templates' => 'name',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::COLUMNS as $table => $column) {
                foreach (DB::table($table)->get(['id', $column]) as $row) {
                    $new = Text::title($row->{$column});
                    if ($new !== $row->{$column}) {
                        DB::table($table)->where('id', $row->id)->update([$column => $new]);
                    }
                }
            }

            foreach (DB::table('form_template_versions')->get(['id', 'pages']) as $version) {
                $old = json_decode($version->pages, true) ?: [];
                $pages = array_map(function ($page) {
                    if (isset($page['title']) && is_string($page['title'])) {
                        $page['title'] = Text::title($page['title']);
                    }
                    if (isset($page['consent']['title']) && is_string($page['consent']['title'])) {
                        $page['consent']['title'] = Text::title($page['consent']['title']);
                    }

                    return $page;
                }, $old);
                if ($pages !== $old) {
                    DB::table('form_template_versions')->where('id', $version->id)->update(['pages' => json_encode($pages)]);
                }
            }
        });
    }

    public function down(): void
    {
        // Capitalization changes are not reversed.
    }
};
