<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('transaction_no', 50)->nullable()->index()->after('id');
            $table->string('job_no', 50)->nullable()->unique()->after('transaction_no');
            $table->date('date_of_joining')->nullable()->after('name');

            // Contact Person 2
            $table->string('contact_person_2')->nullable()->after('email');
            $table->string('mobile_2', 20)->nullable()->after('contact_person_2');
            $table->string('email_2')->nullable()->after('mobile_2');

            // Principal Employer Details
            $table->string('principal_employer_name')->nullable()->after('email_2');
            $table->text('principal_employer_address')->nullable()->after('principal_employer_name');
            $table->string('principal_employer_country', 100)->default('India')->after('principal_employer_address');
            $table->string('principal_employer_state')->nullable()->after('principal_employer_country');
            $table->string('principal_employer_district')->nullable()->after('principal_employer_state');
            $table->string('principal_employer_taluka')->nullable()->after('principal_employer_district');
            $table->string('principal_employer_village')->nullable()->after('principal_employer_taluka');
            $table->string('principal_employer_pincode', 12)->nullable()->after('principal_employer_village');
            $table->boolean('principal_employer_location_manual_entry')->default(false)->after('principal_employer_pincode');

            // Work Order, Unit & GST Details
            $table->string('work_order_code', 100)->nullable()->after('gst_no');
            $table->string('vendor_code', 100)->nullable()->after('work_order_code');
            $table->date('work_order_from')->nullable()->after('vendor_code');
            $table->date('work_order_to')->nullable()->after('work_order_from');
            $table->string('unit_code', 100)->nullable()->after('work_order_to');
            $table->string('unit_name')->nullable()->after('unit_code');
            $table->string('gst_state', 100)->nullable()->after('unit_name');
            $table->text('gst_address_details')->nullable()->after('gst_state');
            $table->text('nature_of_work')->nullable()->after('gst_address_details');

            // Purchase Order Attachment
            $table->string('purchase_order_no', 100)->nullable()->after('nature_of_work');
            $table->string('purchase_order_path')->nullable()->after('purchase_order_no');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'transaction_no',
                'job_no',
                'date_of_joining',
                'contact_person_2',
                'mobile_2',
                'email_2',
                'principal_employer_name',
                'principal_employer_address',
                'principal_employer_country',
                'principal_employer_state',
                'principal_employer_district',
                'principal_employer_taluka',
                'principal_employer_village',
                'principal_employer_pincode',
                'principal_employer_location_manual_entry',
                'work_order_code',
                'vendor_code',
                'work_order_from',
                'work_order_to',
                'unit_code',
                'unit_name',
                'gst_state',
                'gst_address_details',
                'nature_of_work',
                'purchase_order_no',
                'purchase_order_path',
            ]);
        });
    }
};
