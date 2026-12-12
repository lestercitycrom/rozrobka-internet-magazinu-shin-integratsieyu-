<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_promotions', function (Blueprint $table): void {
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
        });

        // Backfill only two unchanged Issue #46 manifest rows. The other
        // rows, including any editor-owned content, keep their existing state.
        DB::transaction(function (): void {
            foreach ([
                'issue-46-offer-early-booking' => [null, '2026-09-24'],
                'issue-46-offer-hotel-collection' => ['2026-09-01', '2026-09-20'],
            ] as $key => [$start, $end]) {
                $row = DB::table('homepage_promotions')
                    ->where('content_key', $key)
                    ->where('publication_status', 'published')
                    ->whereNull(['deleted_at', 'starts_on', 'ends_on'])
                    ->whereNotNull('manifest_hash')
                    ->lockForUpdate()
                    ->first();

                if ($row === null) {
                    continue;
                }

                // Compare the actual fields against the pre-schedule manifest
                // checksum, even if a change outside admin left the hash set.
                $original = array_intersect_key((array) $row, array_flip([
                    'content_key', 'sort_order', 'publication_status', 'title_nb',
                    'short_body_nb', 'body_nb', 'cta_label_nb', 'title_ru',
                    'short_body_ru', 'body_ru', 'cta_label_ru', 'cta_url', 'media_asset_id',
                ]));
                $original['sort_order'] = (int) $original['sort_order'];
                ksort($original);
                $hash = hash('sha256', json_encode($original, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

                if (hash_equals($row->manifest_hash, $hash)) {
                    DB::table('homepage_promotions')->where('id', $row->id)->update([
                        'starts_on' => $start,
                        'ends_on' => $end,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('homepage_promotions', function (Blueprint $table): void {
            $table->dropColumn(['starts_on', 'ends_on']);
        });
    }
};
