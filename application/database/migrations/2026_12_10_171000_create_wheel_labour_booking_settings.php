<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wheel_labour_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('content');
        });

        Schema::table('service_requests', function (Blueprint $table): void {
            $table->json('wheel_labour_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $table) => $table->dropColumn('wheel_labour_details'));
        Schema::dropIfExists('wheel_labour_settings');
    }
};
