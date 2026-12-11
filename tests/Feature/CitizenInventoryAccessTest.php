<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemMaintenance;
use App\Http\Middleware\TrackPageViews;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CitizenInventoryAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([TrackPageViews::class, SystemMaintenance::class]);

        // A stale feature permission must never grant citizens inventory access.
        $citizen = new class extends User {
            public function hasWriteAccess(string $feature): bool
            {
                return true;
            }
        };
        $citizen->forceFill(['id' => 1, 'role' => 'citizen', 'must_change_password' => false]);
        $this->actingAs($citizen);
    }

    public function test_citizens_cannot_view_inventory_even_using_direct_urls(): void
    {
        $this->assertFalse(Route::has('citizen.supplies'));

        foreach (['/citizen/supplies', '/supplies', '/supplies/create', '/admin/supplies'] as $url) {
            $this->getJson($url)->assertForbidden();
            $this->get($url)->assertRedirect(route('landing'));
        }
    }

    public function test_citizens_cannot_change_or_request_stock_even_with_a_stale_permission(): void
    {
        foreach ([
            ['POST', '/supplies'],
            ['DELETE', '/supplies/1'],
            ['DELETE', '/supplies/catalog/1'],
            ['POST', '/supplies/store'],
            ['POST', '/supplies/deposit'],
            ['POST', '/supplies/release'],
            ['POST', '/supplies/item/withdraw'],
            ['POST', '/supplies/batch/withdraw'],
            ['POST', '/admin/supplies/deposit'],
        ] as [$method, $url]) {
            $this->json($method, $url, ['quantity' => 1])->assertForbidden();
        }

        $this->putJson('/supplies/1', ['quantity' => 1])->assertStatus(405);
    }

    public function test_removed_vehicle_endpoint_is_unavailable(): void
    {
        $this->assertFalse(Route::has('vehicle.logs.store'));
        $this->postJson('/vehicle-logs', [])->assertNotFound();
    }
}
