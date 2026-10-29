<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The notes of a custom order (size, cut, packing, delivery ...), written when the visitor picks "Custom order / other fish".
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->text('custom_notes')->nullable()->after('product_other');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropColumn('custom_notes');
        });
    }
};
