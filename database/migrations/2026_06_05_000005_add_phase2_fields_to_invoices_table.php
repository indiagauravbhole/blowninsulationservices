<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('transaction_no', 50)->nullable()->index()->after('id');
            $table->boolean('is_self_created')->default(true)->after('contract_id');
            $table->string('blown_gst_no', 15)->nullable()->after('invoice_date');
            $table->string('blown_gst_state', 100)->nullable()->after('blown_gst_no');
            $table->string('bill_category', 100)->nullable()->after('billing_period_end');
            $table->string('bill_type', 100)->nullable()->after('bill_category');
            $table->string('invoice_file_path')->nullable()->after('amount_billed');

            // Bill Reports (PDF uploads matching Sheet 8)
            $table->string('report_measurement_abstract_path')->nullable()->after('invoice_file_path');
            $table->string('report_material_reconciliation_path')->nullable()->after('report_measurement_abstract_path');
            $table->string('report_checklist_establishment_path')->nullable()->after('report_material_reconciliation_path');
            $table->string('report_site_expansion_path')->nullable()->after('report_checklist_establishment_path');
            $table->string('report_user_attachment_1_path')->nullable()->after('report_site_expansion_path');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'transaction_no',
                'is_self_created',
                'blown_gst_no',
                'blown_gst_state',
                'bill_category',
                'bill_type',
                'invoice_file_path',
                'report_measurement_abstract_path',
                'report_material_reconciliation_path',
                'report_checklist_establishment_path',
                'report_site_expansion_path',
                'report_user_attachment_1_path',
            ]);
        });
    }
};
