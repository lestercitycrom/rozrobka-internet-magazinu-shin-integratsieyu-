<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('easybps_settings', function (Blueprint $table) {
            $table->id();
            $table->json('content');
        });
        DB::table('easybps_settings')->insert(['id' => 1, 'content' => '{}']);
        Schema::table('service_requests', fn (Blueprint $table) => $table->json('easybps_details')->nullable());
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $table) => $table->dropColumn('easybps_details'));
        Schema::dropIfExists('easybps_settings');
    }
};
