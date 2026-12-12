<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasonal_rules', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            foreach (['evening', 'pair', 'group', 'early', 'early_hotel'] as $key) {
                $table->unsignedInteger($key);
            }
            $table->boolean('early_workshop');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seasonal_rules');
    }
};
