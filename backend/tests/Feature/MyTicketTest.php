<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MyTicketTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_view_own_paid_tickets(): void
    {
        $customer = User::factory()->create();
        $ticketType = TicketType::factory()->create();

        // Paid order with ticket
        $paidOrder = Order::factory()->paid()->create(['user_id' => $customer->id]);
        $item1 = OrderItem::factory()->create([
            'order_id' => $paidOrder->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        $paidTicket = Ticket::factory()->create(['order_item_id' => $item1->id]);

        // Pending order with ticket (should not appear)
        $pendingOrder = Order::factory()->pending()->create(['user_id' => $customer->id]);
        $item2 = OrderItem::factory()->create([
            'order_id' => $pendingOrder->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        Ticket::factory()->create(['order_item_id' => $item2->id]);

        $response = $this->actingAs($customer)->getJson('/api/my-tickets');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $paidTicket->id)
            ->assertJsonPath('data.0.code', $paidTicket->code);
    }

    public function test_customer_cannot_see_tickets_of_another_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $ticketType = TicketType::factory()->create();

        $order2 = Order::factory()->paid()->create(['user_id' => $user2->id]);
        $item = OrderItem::factory()->create([
            'order_id' => $order2->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        Ticket::factory()->create(['order_item_id' => $item->id]);

        $response = $this->actingAs($user1)->getJson('/api/my-tickets');

        $response->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
