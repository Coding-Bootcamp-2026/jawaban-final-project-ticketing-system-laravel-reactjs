<?php

namespace Tests\Unit\Models;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderModelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_get_route_key_name_returns_order_code(): void
    {
        $order = new Order;

        $this->assertSame('order_code', $order->getRouteKeyName());
    }

    public function test_release_quota_decrements_sold_count_on_ticket_types(): void
    {
        $ticketType1 = TicketType::factory()->create([
            'quota' => 100,
            'sold' => 10,
        ]);
        $ticketType2 = TicketType::factory()->create([
            'quota' => 50,
            'sold' => 5,
        ]);

        $order = Order::factory()->create();

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType1->id,
            'qty' => 4,
            'price' => $ticketType1->price,
        ]);

        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType2->id,
            'qty' => 2,
            'price' => $ticketType2->price,
        ]);

        $order->load('items');
        $order->releaseQuota();

        $this->assertSame(6, $ticketType1->fresh()->sold);
        $this->assertSame(3, $ticketType2->fresh()->sold);
    }
}
