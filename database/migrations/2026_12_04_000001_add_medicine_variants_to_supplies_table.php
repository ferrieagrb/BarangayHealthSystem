<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            if (!Schema::hasColumn('supplies', 'dosage_form')) {
                $table->string('dosage_form', 50)->nullable();
            }
            if (!Schema::hasColumn('supplies', 'strength')) {
                $table->string('strength', 100)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
    }
};
