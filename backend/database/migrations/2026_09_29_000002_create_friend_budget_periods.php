<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('friend_budget_periods', function (Blueprint $table) {
            $table->date('period_start')->primary();
            $table->unsignedBigInteger('used_bytes')->default(0);
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            // A requested budget hold; traffic_disabled_at confirms node enforcement.
            $table->timestamp('budget_hold_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('budget_hold_at'));
        Schema::dropIfExists('friend_budget_periods');
    }
};
