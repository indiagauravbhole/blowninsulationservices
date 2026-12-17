<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->string('transaction_no', 50)->nullable()->index()->after('id');
            $table->string('vendor_code', 100)->nullable()->after('work_order_code');
            $table->string('unit_code', 100)->nullable()->after('vendor_code');
            $table->string('unit_name')->nullable()->after('unit_code');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn([
                'transaction_no',
                'vendor_code',
                'unit_code',
                'unit_name',
            ]);
        });
    }
};
