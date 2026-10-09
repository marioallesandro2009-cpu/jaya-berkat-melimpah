<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // New default: the 3D hero on computers, the photograph on phones (3D is CPU-heavy there). Sites that were
        // still on the old default ("3d" = everywhere) move to it; "photo" is left alone.
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('hero_mode', 10)->default('auto')->change();
        });

        DB::table('site_settings')->where('hero_mode', '3d')->update(['hero_mode' => 'auto']);
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('hero_mode', 10)->default('3d')->change();
        });

        DB::table('site_settings')->where('hero_mode', 'auto')->update(['hero_mode' => '3d']);
    }
};
