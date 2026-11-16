<?php

namespace Tests\Feature\Console;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ExpirePendingOrdersCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_orders_expire_command_cancels_overdue_orders(): void
    {
        $ticketType = TicketType::factory()->create(['quota' => 10, 'sold' => 2]);
        $overdueOrder = Order::factory()->pending()->create([
            'expires_at' => now()->subMinutes(10),
        ]);
        OrderItem::factory()->create([
            'order_id' => $overdueOrder->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 2,
        ]);

        $this->artisan('orders:expire')
            ->expectsOutput('1 order ditandai expired.')
            ->assertSuccessful();

        $this->assertSame('expired', $overdueOrder->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->sold);
    }
}
