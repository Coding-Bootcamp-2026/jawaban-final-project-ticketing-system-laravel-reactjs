<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TicketTypeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_cannot_access_ticket_types(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->actingAs($customer)->getJson('/api/admin/ticket-types');

        $response->assertForbidden();
    }

    public function test_admin_can_list_ticket_types_filtered_by_event(): void
    {
        $admin = User::factory()->admin()->create();
        $event1 = Event::factory()->create();
        $event2 = Event::factory()->create();

        $ticket1 = TicketType::factory()->create(['event_id' => $event1->id]);
        TicketType::factory()->create(['event_id' => $event2->id]);

        $response = $this->actingAs($admin)->getJson('/api/admin/ticket-types?event_id='.$event1->id);

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticket1->id);
    }

    public function test_admin_can_create_ticket_type(): void
    {
        $admin = User::factory()->admin()->create();
        $event = Event::factory()->create();

        $payload = [
            'event_id' => $event->id,
            'name' => 'Early Bird VIP',
            'price' => 250_000,
            'quota' => 50,
        ];

        $response = $this->actingAs($admin)->postJson('/api/admin/ticket-types', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Early Bird VIP')
            ->assertJsonPath('data.price', 250_000)
            ->assertJsonPath('data.quota', 50);

        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $event->id,
            'name' => 'Early Bird VIP',
            'price' => 250_000,
            'quota' => 50,
        ]);
    }

    public function test_admin_can_update_ticket_type(): void
    {
        $admin = User::factory()->admin()->create();
        $ticketType = TicketType::factory()->create([
            'name' => 'Reguler',
            'price' => 100_000,
            'quota' => 100,
            'sold' => 10,
        ]);

        $payload = [
            'name' => 'Reguler Phase 2',
            'price' => 120_000,
            'quota' => 150,
        ];

        $response = $this->actingAs($admin)->putJson('/api/admin/ticket-types/'.$ticketType->id, $payload);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Reguler Phase 2')
            ->assertJsonPath('data.price', 120_000)
            ->assertJsonPath('data.quota', 150);
    }

    public function test_admin_cannot_update_quota_below_sold_count(): void
    {
        $admin = User::factory()->admin()->create();
        $ticketType = TicketType::factory()->create([
            'quota' => 100,
            'sold' => 25,
        ]);

        $payload = [
            'name' => $ticketType->name,
            'price' => $ticketType->price,
            'quota' => 20, // Less than 25 sold
        ];

        $response = $this->actingAs($admin)->putJson('/api/admin/ticket-types/'.$ticketType->id, $payload);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['quota']);
    }

    public function test_admin_can_delete_unused_ticket_type(): void
    {
        $admin = User::factory()->admin()->create();
        $ticketType = TicketType::factory()->create();

        $response = $this->actingAs($admin)->deleteJson('/api/admin/ticket-types/'.$ticketType->id);

        $response->assertOk()
            ->assertJson(['message' => 'Jenis tiket berhasil dihapus.']);

        $this->assertModelMissing($ticketType);
    }

    public function test_admin_cannot_delete_ticket_type_with_order_items(): void
    {
        $admin = User::factory()->admin()->create();
        $ticketType = TicketType::factory()->create();
        OrderItem::factory()->create(['ticket_type_id' => $ticketType->id]);

        $response = $this->actingAs($admin)->deleteJson('/api/admin/ticket-types/'.$ticketType->id);

        $response->assertUnprocessable()
            ->assertJson(['message' => 'Jenis tiket sudah pernah dipesan sehingga tidak bisa dihapus.']);

        $this->assertModelExists($ticketType);
    }
}
