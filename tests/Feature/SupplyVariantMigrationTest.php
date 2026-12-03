<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplyVariantMigrationTest extends TestCase
{
    public function test_migration_can_complete_a_partial_schema_and_be_rerun_safely(): void
    {
        Schema::create('supplies', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('quantity');
            $table->string('dosage_form')->nullable();
        });
        DB::table('supplies')->insert(['name' => 'Paracetamol', 'quantity' => 10, 'dosage_form' => 'Tablet']);
        $migration = require database_path('migrations/2026_12_04_000001_add_medicine_variants_to_supplies_table.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('supplies', ['name' => 'Paracetamol', 'quantity' => 10, 'dosage_form' => 'Tablet', 'strength' => null]);
    }

    public function test_variant_migration_preserves_existing_stock_without_guessing_its_form(): void
    {
        Schema::create('supplies', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('quantity');
        });
        DB::table('supplies')->insert(['name' => 'Paracetamol', 'quantity' => 10]);
        $migration = require database_path('migrations/2026_12_04_000001_add_medicine_variants_to_supplies_table.php');
        $migration->up();
        $this->assertDatabaseHas('supplies', ['name' => 'Paracetamol', 'quantity' => 10, 'dosage_form' => null, 'strength' => null]);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('supplies', 'dosage_form'));
        $this->assertFalse(Schema::hasColumn('supplies', 'strength'));
        $this->assertDatabaseHas('supplies', ['name' => 'Paracetamol', 'quantity' => 10]);
    }
}
