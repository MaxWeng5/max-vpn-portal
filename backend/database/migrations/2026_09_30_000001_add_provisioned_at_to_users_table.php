<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'provisioned_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('provisioned_at')->nullable()->after('approval_status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'provisioned_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('provisioned_at'));
        }
    }
};
