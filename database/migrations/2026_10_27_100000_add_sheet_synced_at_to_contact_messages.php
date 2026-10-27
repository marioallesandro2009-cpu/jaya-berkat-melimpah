<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the lead was written to the Google Sheet history; null = not there yet (leads:sync-sheet sends it later).
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->timestamp('sheet_synced_at')->nullable()->after('email_failed');
            $table->index('sheet_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropIndex(['sheet_synced_at']);
            $table->dropColumn('sheet_synced_at');
        });
    }
};
