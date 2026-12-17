<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->string('request_status', 30)->default('Approved')->after('admin_name');
            $table->text('gst_address_details')->nullable()->after('gst_state');

            $table->string('moa_number', 100)->nullable()->after('doc_moa_text');
            $table->string('incorporation_number', 100)->nullable()->after('doc_incorporation_text');
            $table->string('pan_number', 20)->nullable()->after('doc_pan_card_text');
            $table->string('pf_registration_number', 100)->nullable()->after('doc_pf_registration_text');
            $table->string('esic_registration_number', 100)->nullable()->after('doc_esic_registration_text');
            $table->string('msme_registration_number', 100)->nullable()->after('doc_msme_registration_text');
            $table->string('iso_registration_number', 100)->nullable()->after('doc_iso_registration_text');
        });
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->dropColumn([
                'request_status',
                'gst_address_details',
                'moa_number',
                'incorporation_number',
                'pan_number',
                'pf_registration_number',
                'esic_registration_number',
                'msme_registration_number',
                'iso_registration_number',
            ]);
        });
    }
};
