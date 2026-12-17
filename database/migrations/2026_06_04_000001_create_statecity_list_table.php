<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('statecity_list')) {
            Schema::create('statecity_list', function (Blueprint $table) {
                $table->id();
                $table->string('state', 150)->index();
                $table->string('district', 150)->index();
                $table->string('taluka', 150)->index();
                $table->string('village', 200);

                $table->index(['state', 'district']);
                $table->index(['state', 'district', 'taluka']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('statecity_list');
    }
};
