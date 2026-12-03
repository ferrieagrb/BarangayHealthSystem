<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->string('dosage_form', 50)->nullable();
            $table->string('strength', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
    }
};
