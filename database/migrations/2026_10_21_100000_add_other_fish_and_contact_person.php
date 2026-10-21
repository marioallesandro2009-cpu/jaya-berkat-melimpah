<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The fish (Latin or English name) a visitor asks for when it is not in the product list.
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->string('product_other', 150)->nullable()->after('product_title');
        });

        // The person buyers are put in touch with (shown in the contact section and the footer).
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('contact_person', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropColumn('product_other');
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn('contact_person');
        });
    }
};
