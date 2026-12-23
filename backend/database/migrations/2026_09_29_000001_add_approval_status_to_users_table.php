<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'approval_status')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            // Existing upstream users remain usable after an upgrade. New public
            // registrations are explicitly created as pending by AuthController.
            $table->string('approval_status', 16)->default('approved')->index()->after('enabled');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'approval_status')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['approval_status']);
                $table->dropColumn('approval_status');
            });
        }
    }
};
