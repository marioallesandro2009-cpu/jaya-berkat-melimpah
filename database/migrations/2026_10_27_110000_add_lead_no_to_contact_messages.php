<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The running number of a lead (1, 2, 3 ... in the order they came in): the "No" of the Excel file and of the
        // Google Sheet history. Not unique on purpose: a lead must never be lost over a number.
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->unsignedInteger('lead_no')->nullable()->after('id');
            $table->index('lead_no');
        });

        $no = 0;
        DB::table('contact_messages')->orderBy('id')->select('id')->each(function (object $row) use (&$no): void {
            DB::table('contact_messages')->where('id', $row->id)->update(['lead_no' => ++$no]);
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropIndex(['lead_no']);
            $table->dropColumn('lead_no');
        });
    }
};
