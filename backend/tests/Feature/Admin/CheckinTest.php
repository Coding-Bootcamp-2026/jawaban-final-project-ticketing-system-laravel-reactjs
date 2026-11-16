<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CheckinTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_cannot_perform_checkin(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->actingAs($customer)->postJson('/api/admin/checkin', [
            'code' => 'TKT-TEST123456',
        ]);

        $response->assertForbidden();
    }

    public function test_admin_can_checkin_valid_paid_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->paid()->create();
        $ticketType = TicketType::factory()->create();
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        $ticket = Ticket::factory()->create([
            'order_item_id' => $item->id,
            'checked_in_at' => null,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/admin/checkin', [
            'code' => $ticket->code,
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Check-in berhasil.')
            ->assertJsonPath('data.code', $ticket->code);

        $this->assertNotNull($ticket->fresh()->checked_in_at);
    }

    public function test_checkin_fails_when_ticket_does_not_exist(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->postJson('/api/admin/checkin', [
            'code' => 'TKT-NONEXISTENT',
        ]);

        $response->assertNotFound()
            ->assertJson(['message' => 'Tiket tidak ditemukan.']);
    }

    public function test_checkin_fails_when_order_is_not_paid(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->pending()->create();
        $ticketType = TicketType::factory()->create();
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        $ticket = Ticket::factory()->create([
            'order_item_id' => $item->id,
            'checked_in_at' => null,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/admin/checkin', [
            'code' => $ticket->code,
        ]);

        $response->assertUnprocessable()
            ->assertJson(['message' => 'Order tiket ini belum lunas.']);

        $this->assertNull($ticket->fresh()->checked_in_at);
    }

    public function test_checkin_fails_when_ticket_is_already_checked_in(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->paid()->create();
        $ticketType = TicketType::factory()->create();
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
        ]);
        $ticket = Ticket::factory()->checkedIn()->create([
            'order_item_id' => $item->id,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/admin/checkin', [
            'code' => $ticket->code,
        ]);

        $response->assertUnprocessable();
    }
}
