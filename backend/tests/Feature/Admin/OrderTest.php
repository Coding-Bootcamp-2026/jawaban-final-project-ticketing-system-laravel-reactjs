<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_cannot_access_admin_orders(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->actingAs($customer)->getJson('/api/admin/orders');

        $response->assertForbidden();
    }

    public function test_admin_can_list_orders_and_filter_by_status(): void
    {
        $admin = User::factory()->admin()->create();

        $paidOrder = Order::factory()->paid()->create();
        Order::factory()->pending()->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/orders?status=paid');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $paidOrder->id);
    }

    public function test_admin_can_search_orders_by_order_code(): void
    {
        $admin = User::factory()->admin()->create();

        $order = Order::factory()->create(['order_code' => 'INV-20261105-UNIQUE']);
        Order::factory()->create(['order_code' => 'INV-20261105-OTHERX']);

        $response = $this->actingAs($admin)->getJson('/api/admin/orders?search=UNIQUE');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_code', $order->order_code);
    }
}
