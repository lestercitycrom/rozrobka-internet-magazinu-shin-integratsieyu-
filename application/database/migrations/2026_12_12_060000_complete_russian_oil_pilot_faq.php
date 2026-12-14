<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $copy = require database_path('data/2026_12_12_russian_oil_copy.php');

        DB::transaction(static function () use ($copy): void {
            $page = DB::table('service_pages')->where('slug', 'oljeskift')->lockForUpdate()->first(['id', 'slug', 'body_ru']);
            // SQL text equality may ignore case, accents or trailing spaces.
            // Compare the locked row in PHP so even a one-byte editorial change is preserved.
            if ($page === null || $page->slug !== 'oljeskift' || $page->body_ru !== $copy['original']) {
                return;
            }
            DB::table('service_pages')->where('id', $page->id)->where('body_ru', $copy['original'])
                ->update(['body_ru' => $copy['completed']]);
        });
    }

    public function down(): void
    {
        // An editor may already have bound images to the new section keys.
        // A code rollback must not remove published copy or orphan those bindings.
    }
};
