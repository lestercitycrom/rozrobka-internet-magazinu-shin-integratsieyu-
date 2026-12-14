<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('storefront_settings', 'launch_feedback_enabled')) {
            Schema::table('storefront_settings', function (Blueprint $table): void {
                $table->boolean('launch_feedback_enabled')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('launch_feedback_enabled');
        });
    }
};
