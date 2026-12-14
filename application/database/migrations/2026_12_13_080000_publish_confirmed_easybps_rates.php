<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $settings = DB::table('easybps_settings')->where('id', 1);
            $json = $settings->lockForUpdate()->value('content');
            if ($json === null) {
                return;
            }

            $content = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $changed = false;
            foreach ([
                'basic' => ['suv' => 1390, 'xl' => 1890],
                'premium' => ['suv' => 3990, 'xl' => 5290],
                'plus' => ['suv' => 5190, 'xl' => 6690],
                'one' => ['suv' => 4000, 'xl' => 5200],
                'two' => ['suv' => 6000, 'xl' => 7900],
                'three' => ['suv' => 9200],
            ] as $package => $rates) {
                foreach ($rates as $category => $rate) {
                    // An admin save stored the old null defaults along with every other field.
                    // Missing cells already use the new defaults; keep all explicitly priced cells.
                    if (array_key_exists($category, $content['prices'][$package] ?? []) && $content['prices'][$package][$category] === null) {
                        $content['prices'][$package][$category] = $rate;
                        $changed = true;
                    }
                }
            }

            if ($changed) {
                $settings->update(['content' => json_encode($content, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        // Do not revert published rates or overwrite any later admin edits.
    }
};
