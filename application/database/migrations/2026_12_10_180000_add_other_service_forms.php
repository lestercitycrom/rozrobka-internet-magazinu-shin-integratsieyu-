<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', fn (Blueprint $t) => $t->json('other_quote')->nullable());
        Schema::table('service_pages', fn (Blueprint $t) => $t->json('other_form')->nullable());
        Schema::create('service_travel_fees', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->unsignedInteger('amount');
        });
        DB::table('service_travel_fees')->insert(['id' => 1, 'amount' => 500]);
    }

    public function down(): void
    {
        Schema::table('service_requests', fn (Blueprint $t) => $t->dropColumn('other_quote'));
        Schema::table('service_pages', fn (Blueprint $t) => $t->dropColumn('other_form'));
        Schema::dropIfExists('service_travel_fees');
    }
};
