<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oil_catalog_vehicles', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->unsignedBigInteger('make_id');
            $table->unsignedBigInteger('model_id');
            $table->string('make_name');
            $table->string('model_name');
            $table->string('type_name');
            $table->string('engine_code')->nullable();
            $table->unsignedSmallInteger('year_start')->nullable();
            $table->unsignedSmallInteger('year_end')->nullable();
            $table->unsignedSmallInteger('power_kw')->nullable();
            $table->string('fuel')->nullable();
            $table->unsignedInteger('service_fill_ml')->nullable();
            // Fixed-width UTC source timestamps; preserve microseconds on SQLite and MySQL.
            $table->char('selector_updated_at', 27)->nullable();
            $table->char('captured_at', 27)->nullable();
            $table->unsignedBigInteger('source_response_id')->nullable();
            $table->index(['make_id', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oil_catalog_vehicles');
    }
};
