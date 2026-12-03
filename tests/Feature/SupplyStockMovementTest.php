<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemMaintenance;
use App\Http\Middleware\TrackPageViews;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplyStockMovementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([TrackPageViews::class, SystemMaintenance::class]);
        Schema::create('supplies', function (Blueprint $table) {
            $table->id();
            $table->string('dosage_form')->nullable(); $table->string('strength')->nullable();
            $table->string('name');
            $table->string('category');
            $table->string('item_number')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('unit')->nullable();
            $table->string('supplier')->nullable();
            $table->text('description')->nullable();
            $table->integer('min_stock')->default(5);
            $table->integer('quantity');
            $table->date('expiration_date')->nullable();
            $table->string('status')->default('Available');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('supply_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->unsignedBigInteger('supply_id');
            $table->integer('quantity');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('citizen_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $this->actingAs($this->worker(true));
    }

    public function test_excess_release_is_rejected_without_changing_stock_or_logs(): void
    {
        $supply = $this->stock(20);
        $this->post('/supplies/release', ['id' => $supply->id, 'quantity' => 21, 'citizen_id' => 42])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(20, $supply->fresh()->quantity);
        $this->assertDatabaseCount('supply_logs', 0);
    }

    public function test_release_deducts_only_the_recorded_quantity(): void
    {
        $supply = $this->stock(20);
        $this->post('/supplies/release', ['id' => $supply->id, 'quantity' => 3, 'citizen_id' => 42])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(17, $supply->fresh()->quantity);
        $this->assertDatabaseHas('supply_logs', [
            'action' => 'release', 'supply_id' => $supply->id, 'quantity' => 3, 'citizen_id' => 42,
        ]);
    }

    public function test_item_withdrawal_uses_earliest_expiring_packs_and_keeps_other_items(): void
    {
        $earlier = $this->stock(5, ['expiration_date' => '2027-01-01']);
        $later = $this->stock(7, ['expiration_date' => '2028-01-01']);
        $other = $this->stock(9, ['name' => 'Other item']);
        $otherCategory = $this->stock(10, ['category' => 'Other category']);

        $this->post('/supplies/item/withdraw', ['supply_id' => $later->id, 'quantity' => 8])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame(0, $earlier->fresh()->quantity);
        $this->assertSame('Out of Stock', $earlier->fresh()->status);
        $this->assertSame(4, $later->fresh()->quantity);
        $this->assertSame(9, $other->fresh()->quantity);
        $this->assertSame(10, $otherCategory->fresh()->quantity);
        $this->assertNotSoftDeleted($earlier);
        $this->assertDatabaseCount('supply_logs', 2);
        $this->assertSame(8, (int) DB::table('supply_logs')->sum('quantity'));
    }

    public function test_excess_item_withdrawal_keeps_every_pack_unchanged(): void
    {
        $first = $this->stock(5);
        $second = $this->stock(7);
        $this->post('/supplies/item/withdraw', ['supply_id' => $first->id, 'quantity' => 13])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(5, $first->fresh()->quantity);
        $this->assertSame(7, $second->fresh()->quantity);
        $this->assertDatabaseCount('supply_logs', 0);
    }

    public function test_stock_deduction_rolls_back_when_its_audit_log_cannot_be_saved(): void
    {
        $supply = $this->stock(20);
        Schema::drop('supply_logs');
        $this->postJson('/supplies/release', ['id' => $supply->id, 'quantity' => 3, 'citizen_id' => 42])
            ->assertServerError();
        $this->assertSame(20, $supply->fresh()->quantity);
    }

    public function test_read_only_worker_cannot_release_or_withdraw_stock(): void
    {
        $supply = $this->stock(20);
        $this->actingAs($this->worker(false));
        $this->postJson('/supplies/release', ['id' => $supply->id, 'quantity' => 3, 'citizen_id' => 42])->assertForbidden();
        $this->postJson('/supplies/item/withdraw', ['supply_id' => $supply->id, 'quantity' => 3])->assertForbidden();
        $this->postJson('/supplies/batch/withdraw', ['supply_id' => $supply->id, 'quantity' => 3])->assertForbidden();
        $this->assertSame(20, $supply->fresh()->quantity);
        $this->assertDatabaseCount('supply_logs', 0);
    }

    public function test_catalog_allows_different_forms_and_strengths_but_rejects_the_same_variant(): void
    {
        $base = ['name' => 'Paracetamol', 'category' => 'Medicine', 'min_stock' => 5];
        foreach ([['Tablet', '500 mg'], ['Tablet', '250 mg'], ['Suspension', '250 mg/5 mL']] as [$form, $strength]) {
            $this->postJson('/supplies/store', $base + ['dosage_form' => $form, 'strength' => $strength])
                ->assertRedirect(route('supplies.index'))->assertSessionHasNoErrors();
        }
        $this->postJson('/supplies/store', $base + ['dosage_form' => 'Tablet', 'strength' => '500mg'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('supplies', 3);
        $this->assertSame(0, (int) Supply::sum('quantity'));
        $this->assertDatabaseHas('supplies', ['dosage_form' => 'Suspension', 'strength' => '250 mg/5 mL']);
    }

    public function test_non_medicine_catalog_keeps_form_and_strength_optional_and_saves_notes(): void
    {
        $this->postJson('/supplies/store', [
            'name' => 'Gauze', 'category' => 'Medical Supplies', 'min_stock' => 2, 'description' => 'Sterile packs',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplies', ['name' => 'Gauze', 'dosage_form' => null, 'strength' => null, 'description' => 'Sterile Packs']);
    }

    public function test_deposit_targets_the_selected_variant_and_inherits_its_details(): void
    {
        $tablet = $this->stock(0, ['name' => 'Paracetamol', 'dosage_form' => 'Tablet', 'strength' => '500 mg']);
        $liquid = $this->stock(8, ['name' => 'Paracetamol', 'dosage_form' => 'Suspension', 'strength' => '250 mg/5 mL']);
        $this->post('/supplies/deposit', [
            'supply_id' => $tablet->id, 'dosage_form' => 'Suspension', 'strength' => 'ignored',
            'packs' => [['quantity' => 12, 'unit' => 'tablets', 'expiration_date' => '2028-01-01']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplies', ['name' => 'Paracetamol', 'dosage_form' => 'Tablet', 'strength' => '500 mg', 'quantity' => 12, 'unit' => 'tablets']);
        $this->assertSame(8, $liquid->fresh()->quantity);
        $this->assertDatabaseCount('supply_logs', 1);
    }

    public function test_ambiguous_name_only_deposits_and_withdrawals_require_a_variant(): void
    {
        $this->stock(5, ['dosage_form' => 'Tablet', 'strength' => '500 mg']);
        $this->stock(8, ['dosage_form' => 'Syrup', 'strength' => '250 mg/5 mL']);
        $this->postJson('/supplies/deposit', [
            'name' => 'Test item', 'packs' => [['quantity' => 4, 'expiration_date' => '2028-01-01']],
        ])->assertUnprocessable()->assertJsonValidationErrors('supply_id');
        $this->postJson('/supplies/item/withdraw', ['name' => 'Test item', 'quantity' => 4])
            ->assertUnprocessable()->assertJsonValidationErrors('supply_id');
        $this->assertSame(13, (int) Supply::sum('quantity'));
        $this->assertDatabaseCount('supply_logs', 0);
    }

    public function test_withdrawing_a_variant_does_not_consume_other_forms_strengths_or_legacy_stock(): void
    {
        $tablet = $this->stock(5, ['dosage_form' => 'Tablet', 'strength' => '500 mg']);
        $otherStrength = $this->stock(9, ['dosage_form' => 'Tablet', 'strength' => '250 mg']);
        $liquid = $this->stock(7, ['dosage_form' => 'Syrup', 'strength' => '500 mg']);
        $legacy = $this->stock(12);
        $this->postJson('/supplies/item/withdraw', ['supply_id' => $tablet->id, 'quantity' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->post('/supplies/item/withdraw', ['supply_id' => $tablet->id, 'quantity' => 3])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $tablet->fresh()->quantity);
        $this->assertSame(9, $otherStrength->fresh()->quantity);
        $this->assertSame(7, $liquid->fresh()->quantity);
        $this->assertSame(12, $legacy->fresh()->quantity);
    }

    public function test_deposit_rolls_back_when_the_log_cannot_be_saved(): void
    {
        $catalog = $this->stock(0);
        Schema::drop('supply_logs');
        $this->postJson('/supplies/deposit', [
            'supply_id' => $catalog->id, 'packs' => [['quantity' => 4, 'expiration_date' => '2028-01-01']],
        ])->assertServerError();
        $this->assertDatabaseCount('supplies', 1);
    }

    public function test_legacy_inventory_can_deposit_and_withdraw_without_variant_columns(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
        $catalog = $this->stock(10);
        $other = $this->stock(8, ['category' => 'Other']);
        $this->post('/supplies/deposit', [
            'supply_id' => $catalog->id,
            'packs' => [['item_number' => 'LEGACY-1', 'quantity' => 4, 'expiration_date' => '2030-01-01']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/supplies/item/withdraw', ['supply_id' => $catalog->id, 'quantity' => 12])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, (int) Supply::where('category', 'Medicine')->sum('quantity'));
        $this->assertSame(8, $other->fresh()->quantity);
        $this->assertDatabaseCount('supply_logs', 3);
    }

    public function test_legacy_catalog_creation_never_silently_discards_requested_variant_details(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
        $base = ['name' => 'Paracetamol', 'category' => 'Medicine', 'min_stock' => 5];
        $this->postJson('/supplies/store', $base + ['dosage_form' => 'Tablet', 'strength' => '500 mg'])
            ->assertUnprocessable()->assertJsonValidationErrors('dosage_form');
        $this->assertDatabaseCount('supplies', 0);
        $this->post('/supplies/store', $base)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplies', ['name' => 'Paracetamol', 'quantity' => 0]);
    }

    public function test_variant_migration_unblocks_bhw_catalog_creation_and_preserves_existing_stock(): void
    {
        $existing = $this->stock(20, ['name' => 'Existing medicine']);
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
        $item = [
            'name' => 'Paracetamol', 'category' => 'Medicine', 'dosage_form' => 'Tablet',
            'strength' => '500mg', 'min_stock' => 10,
        ];
        $this->postJson('/supplies/store', $item)
            ->assertUnprocessable()->assertJsonValidationErrors('dosage_form');

        (require database_path('migrations/2026_12_04_000001_add_medicine_variants_to_supplies_table.php'))->up();

        $this->post('/supplies/store', $item)
            ->assertRedirect(route('supplies.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplies', $item + ['quantity' => 0, 'status' => 'Out of Stock']);
        $this->assertSame(20, $existing->fresh()->quantity);
        $this->assertDatabaseCount('supplies', 2);
    }

    public function test_duplicate_pack_codes_return_validation_errors_without_changing_stock(): void
    {
        $catalog = $this->stock(10, ['item_number' => 'EXISTING-1']);
        $pack = ['quantity' => 4, 'expiration_date' => '2030-01-01'];
        $this->postJson('/supplies/deposit', [
            'supply_id' => $catalog->id, 'packs' => [$pack + ['item_number' => 'EXISTING-1']],
        ])->assertUnprocessable()->assertJsonValidationErrors('packs.0.item_number');
        $this->postJson('/supplies/deposit', [
            'supply_id' => $catalog->id,
            'packs' => [$pack + ['item_number' => 'NEW-1'], $pack + ['item_number' => 'new-1']],
        ])->assertUnprocessable()->assertJsonValidationErrors('packs.1.item_number');
        $this->assertDatabaseCount('supplies', 1);
        $this->assertDatabaseCount('supply_logs', 0);
    }

    public function test_unsupported_supply_updates_do_not_call_a_missing_controller_method(): void
    {
        $stock = $this->stock(10);
        $this->putJson('/supplies/'.$stock->id, ['quantity' => 99])->assertStatus(405);
        $this->assertSame(10, $stock->fresh()->quantity);
    }

    public function test_bhw_inventory_displays_returned_validation_errors(): void
    {
        $this->prepareInventoryViews();
        $errors = new \Illuminate\Support\ViewErrorBag;
        $errors->put('default', new \Illuminate\Support\MessageBag(['packs.0.item_number' => 'This pack code already exists.']));
        $this->withSession(['errors' => $errors])->get(route('supplies.index'))
            ->assertOk()->assertSee('This pack code already exists.')->assertSee('role="alert"', false);
    }

    public function test_legacy_inventory_search_works_for_bhw_and_admin(): void
    {
        Schema::table('supplies', fn (Blueprint $table) => $table->dropColumn(['dosage_form', 'strength']));
        $this->prepareInventoryViews();
        $stock = $this->stock(10, ['name' => 'Paracetamol']);
        foreach (['bhw' => 'supplies.index', 'admin' => 'admin.supplies'] as $role => $route) {
            $user = $this->worker(true); $user->role = $role;
            $response = $this->actingAs($user)->get(route($route, ['search' => 'Paracetamol']))
                ->assertOk()->assertSee('Paracetamol');
            $this->assertSame([$stock->id], $response->viewData('supplies')->pluck('id')->all());
        }
    }

    public function test_bhw_and_admin_inventory_render_separate_variants_and_catalog_fields(): void
    {
        $this->prepareInventoryViews();
        $tablet = $this->stock(10, ['name' => 'Paracetamol', 'dosage_form' => 'Tablet', 'strength' => '500 mg']);
        $liquid = $this->stock(3, ['name' => 'Paracetamol', 'dosage_form' => 'Suspension', 'strength' => '250 mg/5 mL']);
        foreach (['bhw' => 'supplies.index', 'admin' => 'admin.supplies'] as $role => $route) {
            $user = $this->worker(true); $user->role = $role;
            $this->actingAs($user)->get(route($route))->assertOk()
                ->assertSee($tablet->display_name)->assertSee($liquid->display_name)
                ->assertSee('data-supply-id="'.$tablet->id.'"', false)
                ->assertSee('data-supply-id="'.$liquid->id.'"', false);
        }
        $this->actingAs($this->worker(true))->get(route('supplies.create'))->assertOk()
            ->assertSee('name="dosage_form"', false)->assertSee('name="strength"', false)
            ->assertSee('Syrup')->assertSee('Capsule');
    }

    private function stock(int $quantity, array $extra = []): Supply
    {
        return Supply::create($extra + ['name' => 'Test item', 'category' => 'Medicine', 'quantity' => $quantity]);
    }

    private function prepareInventoryViews(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id(); $table->string('key'); $table->text('value')->nullable();
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->timestamps(); $table->softDeletes();
        });
    }

    private function worker(bool $write): User
    {
        $user = new class extends User {
            public bool $canWrite = false;

            public function hasWriteAccess(string $feature): bool
            {
                return $this->canWrite;
            }

            public function hasReadAccess($feature)
            {
                return true;
            }
        };
        $user->forceFill(['id' => 1, 'role' => 'bhw', 'must_change_password' => false]);
        $user->canWrite = $write;

        return $user;
    }
}
