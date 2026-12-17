<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_compliance_filings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('contract_id')->index();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->string('document_type', 60);
            $table->string('challan_number', 120)->nullable();
            $table->date('challan_date')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 30)->default('Pending');
            $table->text('remarks')->nullable();
            $table->string('uploaded_by')->nullable();
            $table->timestamps();

            $table->unique(['contract_id', 'month', 'year', 'document_type'], 'hr_compliance_filings_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_compliance_filings');
    }
};
