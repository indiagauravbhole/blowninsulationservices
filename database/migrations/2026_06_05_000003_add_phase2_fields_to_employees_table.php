<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Identifiers & Workflow
            $table->string('employee_code', 50)->nullable()->unique()->after('id');
            $table->string('transaction_id', 50)->nullable()->index()->after('employee_code');
            $table->string('request_status', 30)->default('Approved')->after('emp_status');

            // Address & Statutory Register Metadata
            $table->boolean('same_as_permanent_address')->default(false)->after('present_address');
            $table->string('reason_for_exit')->nullable()->after('exited_at');
            $table->string('service_book_no', 100)->nullable()->after('esic_number');
            $table->string('lwf_number', 100)->nullable()->after('service_book_no');
            $table->string('doc_signature')->nullable()->after('doc_photo');

            // Salary Payment Information
            $table->decimal('day_rate', 10, 2)->nullable()->after('doc_education_certificate_text');
            $table->decimal('hra', 10, 2)->default(0)->after('day_rate');
            $table->decimal('site_allowance', 10, 2)->default(0)->after('hra');
            $table->string('monthly_payment_type', 50)->nullable()->after('site_allowance');
            $table->decimal('monthly_basic', 10, 2)->default(0)->after('monthly_payment_type');
            $table->decimal('special_basic', 10, 2)->default(0)->after('monthly_basic');
            $table->decimal('da', 10, 2)->default(0)->after('special_basic');
            $table->decimal('bonus_rate', 5, 2)->default(8.33)->after('da');

            // Leave Information (annual entitlements)
            $table->unsignedSmallInteger('pl_entitlement')->default(15)->after('bonus_rate');
            $table->unsignedSmallInteger('cl_entitlement')->default(7)->after('pl_entitlement');
            $table->unsignedSmallInteger('sl_entitlement')->default(7)->after('cl_entitlement');

            // Deduction Information
            $table->decimal('advance_site_allow_deduction', 10, 2)->default(0)->after('sl_entitlement');
            $table->boolean('pf_applicable')->default(true)->after('advance_site_allow_deduction');
            $table->decimal('pf_rate', 5, 2)->default(12.00)->after('pf_applicable');
            $table->boolean('esic_applicable')->default(true)->after('pf_rate');
            $table->decimal('esic_rate', 5, 2)->default(0.75)->after('esic_applicable');
            $table->decimal('ptax_amount', 10, 2)->default(0)->after('esic_rate');
            $table->decimal('glwf_amount', 10, 2)->default(0)->after('ptax_amount');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'employee_code',
                'transaction_id',
                'request_status',
                'same_as_permanent_address',
                'reason_for_exit',
                'service_book_no',
                'lwf_number',
                'doc_signature',
                'day_rate',
                'hra',
                'site_allowance',
                'monthly_payment_type',
                'monthly_basic',
                'special_basic',
                'da',
                'bonus_rate',
                'pl_entitlement',
                'cl_entitlement',
                'sl_entitlement',
                'advance_site_allow_deduction',
                'pf_applicable',
                'pf_rate',
                'esic_applicable',
                'esic_rate',
                'ptax_amount',
                'glwf_amount',
            ]);
        });
    }
};
