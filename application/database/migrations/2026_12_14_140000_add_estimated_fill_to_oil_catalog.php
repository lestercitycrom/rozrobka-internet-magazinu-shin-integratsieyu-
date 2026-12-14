<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oil_catalog_vehicles', function (Blueprint $table) {
            $table->unsignedInteger('estimated_fill_ml')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('oil_catalog_vehicles', function (Blueprint $table) {
            $table->dropColumn('estimated_fill_ml');
        });
    }
};
