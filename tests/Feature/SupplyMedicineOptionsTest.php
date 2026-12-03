<?php

namespace Tests\Feature;

use App\Models\Supply;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplyMedicineOptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('quantity');
            $table->softDeletes();
        });
    }

    public function test_picker_uses_only_existing_columns_before_the_inventory_migration(): void
    {
        DB::table('supplies')->insert([
            ['name' => 'Paracetamol', 'quantity' => 10],
            ['name' => 'Paracetamol', 'quantity' => 5],
            ['name' => 'Empty supply', 'quantity' => 0],
        ]);
        $query = Supply::medicineOptions();
        $this->assertSame(['name'], $query->getQuery()->columns);
        $medicines = $query->paginate(10, ['*'], 'medicine_page');
        $this->assertSame(1, $medicines->total());
        $this->assertSame('Paracetamol', $medicines->first()->display_name);
    }

    public function test_migrated_picker_keeps_forms_and_strengths_distinct(): void
    {
        (require database_path('migrations/2026_12_04_000001_add_medicine_variants_to_supplies_table.php'))->up();
        foreach ([['Tablet', '500 mg'], ['Tablet', '500 mg'], ['Suspension', '250 mg/5 mL']] as [$form, $strength]) {
            DB::table('supplies')->insert(['name' => 'Paracetamol', 'quantity' => 10, 'dosage_form' => $form, 'strength' => $strength]);
        }
        $medicines = Supply::medicineOptions()->paginate(10, ['*'], 'medicine_page');
        $this->assertSame(2, $medicines->total());
        $this->assertEqualsCanonicalizing(
            ['Paracetamol — 500 mg — Tablet', 'Paracetamol — 250 mg/5 mL — Suspension'],
            $medicines->pluck('display_name')->all()
        );
    }

    public function test_picker_also_handles_a_partially_migrated_schema(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->string('strength')->nullable());
        DB::table('supplies')->insert(['name' => 'Paracetamol', 'quantity' => 10, 'strength' => '500 mg']);
        $query = Supply::medicineOptions();
        $this->assertSame(['name', 'strength'], $query->getQuery()->columns);
        $this->assertSame('Paracetamol — 500 mg', $query->first()->display_name);
    }
}
