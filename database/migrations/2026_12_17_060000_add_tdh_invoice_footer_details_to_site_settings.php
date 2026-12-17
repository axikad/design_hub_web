<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('tdh_invoice_email')->nullable()->after('tdh_supply_sac');
            $table->string('tdh_invoice_website')->nullable()->after('tdh_invoice_email');
            $table->string('tdh_cin', 40)->nullable()->after('tdh_invoice_website');
            $table->string('tdh_udyam_number', 40)->nullable()->after('tdh_cin');
            $table->string('tdh_authorized_signatory')->nullable()->after('tdh_udyam_number');
            $table->text('tdh_invoice_footer_note')->nullable()->after('tdh_authorized_signatory');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'tdh_invoice_email',
                'tdh_invoice_website',
                'tdh_cin',
                'tdh_udyam_number',
                'tdh_authorized_signatory',
                'tdh_invoice_footer_note',
            ]);
        });
    }
};
