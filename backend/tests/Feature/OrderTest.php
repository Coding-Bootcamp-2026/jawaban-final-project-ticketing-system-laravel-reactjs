<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_list_only_own_orders(): void
    {
        $customer1 = User::factory()->create();
        $customer2 = User::factory()->create();

        $order1 = Order::factory()->create(['user_id' => $customer1->id]);
        Order::factory()->create(['user_id' => $customer2->id]);

        $response = $this->actingAs($customer1)->getJson('/api/orders');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order1->id);
    }

    public function test_customer_can_view_own_order_detail(): void
    {
        $customer = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $customer->id]);
        $ticketType = TicketType::factory()->create();
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
        ]);

        $response = $this->actingAs($customer)->getJson('/api/orders/'.$order->order_code);

        $response->assertOk()
            ->assertJsonPath('data.order_code', $order->order_code)
            ->assertJsonPath('data.id', $order->id);
    }

    public function test_customer_cannot_view_another_customers_order(): void
    {
        $customer1 = User::factory()->create();
        $customer2 = User::factory()->create();

        $order2 = Order::factory()->create(['user_id' => $customer2->id]);

        $response = $this->actingAs($customer1)->getJson('/api/orders/'.$order2->order_code);

        $response->assertNotFound();
    }
}
