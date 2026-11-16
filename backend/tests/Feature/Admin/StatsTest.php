<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StatsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_cannot_access_stats(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->actingAs($customer)->getJson('/api/admin/stats');

        $response->assertForbidden();
    }

    public function test_admin_can_view_stats(): void
    {
        $admin = User::factory()->admin()->create();

        Order::factory()->paid()->create(['total' => 300_000]);
        Order::factory()->pending()->create(['total' => 150_000]);
        Event::factory()->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/stats');

        $response->assertOk()
            ->assertJsonPath('data.revenue', 300_000)
            ->assertJsonPath('data.paid_orders', 1)
            ->assertJsonPath('data.pending_orders', 1)
            ->assertJsonStructure([
                'data' => [
                    'revenue',
                    'paid_orders',
                    'pending_orders',
                    'tickets_issued',
                    'tickets_checked_in',
                    'events',
                    'recent_orders',
                ],
            ]);
    }
}
