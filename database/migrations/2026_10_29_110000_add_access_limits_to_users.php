<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // access_revoked_at: the account stays (so there is a record of who had access) but cannot enter the panel.
        // access_expires_at: temporary access (contractor, intern): after this moment the panel is closed to the account.
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('access_revoked_at')->nullable()->after('is_admin');
            $table->timestamp('access_expires_at')->nullable()->after('access_revoked_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['access_revoked_at', 'access_expires_at']);
        });
    }
};
