<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unauthenticated_user_cannot_checkout(): void
    {
        $response = $this->postJson('/api/checkout', [
            'items' => [
                ['ticket_type_id' => 1, 'qty' => 1],
            ],
        ]);

        $response->assertUnauthorized();
    }

    public function test_authenticated_customer_can_checkout_tickets(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->published()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'price' => 125_000,
            'quota' => 20,
            'sold' => 0,
        ]);

        $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andReturn('dummy-snap-token-xyz');
        });

        $response = $this->actingAs($user)->postJson('/api/checkout', [
            'items' => [
                ['ticket_type_id' => $ticketType->id, 'qty' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.total', 250_000)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.snap_token', 'dummy-snap-token-xyz');

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'total' => 250_000,
            'status' => 'pending',
        ]);
        $this->assertSame(2, $ticketType->fresh()->sold);
    }

    public function test_checkout_fails_validation_when_items_are_missing(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/checkout', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    public function test_checkout_fails_validation_when_ticket_type_does_not_exist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/checkout', [
            'items' => [
                ['ticket_type_id' => 9999, 'qty' => 1],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.ticket_type_id']);
    }

    public function test_checkout_fails_when_quota_is_insufficient(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->published()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'quota' => 1,
            'sold' => 1,
        ]);

        $response = $this->actingAs($user)->postJson('/api/checkout', [
            'items' => [
                ['ticket_type_id' => $ticketType->id, 'qty' => 1],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }
}
