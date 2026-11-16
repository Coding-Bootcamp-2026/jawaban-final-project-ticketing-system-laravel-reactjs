<?php

namespace Tests\Unit\Services;

use App\Mail\OrderExpiredMail;
use App\Mail\PaymentSuccessMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use App\Services\MidtransService;
use App\Services\OrderService;
use Exception;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_checkout_creates_order_reserves_quota_and_assigns_snap_token(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $event = Event::factory()->published()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'price' => 100_000,
            'quota' => 10,
            'sold' => 0,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andReturn('dummy-snap-token-123');
        });

        $service = new OrderService($mockMidtrans);

        $order = $service->checkout($user, [
            ['ticket_type_id' => $ticketType->id, 'qty' => 2],
        ]);

        $this->assertSame('pending', $order->status);
        $this->assertSame(200_000, $order->total);
        $this->assertSame('dummy-snap-token-123', $order->snap_token);
        $this->assertSame(2, $ticketType->fresh()->sold);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'total' => 200_000]);
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'qty' => 2]);
    }

    public function test_checkout_throws_validation_exception_when_event_is_not_published(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->draft()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'quota' => 10,
            'sold' => 0,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $this->expectException(ValidationException::class);

        $service->checkout($user, [
            ['ticket_type_id' => $ticketType->id, 'qty' => 1],
        ]);
    }

    public function test_checkout_throws_validation_exception_when_quota_is_insufficient(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->published()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'quota' => 5,
            'sold' => 4,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $this->expectException(ValidationException::class);

        $service->checkout($user, [
            ['ticket_type_id' => $ticketType->id, 'qty' => 2],
        ]);
    }

    public function test_checkout_cancels_order_when_midtrans_fails(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->published()->create();
        $ticketType = TicketType::factory()->create([
            'event_id' => $event->id,
            'quota' => 10,
            'sold' => 0,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class, function (MockInterface $mock) {
            $mock->shouldReceive('createSnapToken')
                ->once()
                ->andThrow(new Exception('Midtrans API error'));
        });

        $service = new OrderService($mockMidtrans);

        try {
            $service->checkout($user, [
                ['ticket_type_id' => $ticketType->id, 'qty' => 2],
            ]);
            $this->fail('Expected HttpException 502 was not thrown');
        } catch (HttpException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }

        $this->assertSame(0, $ticketType->fresh()->sold);
        $this->assertDatabaseHas('orders', ['status' => 'failed']);
    }

    public function test_handle_notification_marks_order_as_paid_and_generates_tickets(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $order = Order::factory()->pending()->create(['user_id' => $user->id]);
        $ticketType = TicketType::factory()->create();
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 2,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $payload = [
            'order_id' => $order->order_code,
            'transaction_id' => 'midtrans-trx-123',
            'payment_type' => 'bank_transfer',
            'transaction_status' => 'settlement',
        ];

        $service->handleNotification($payload);

        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertCount(2, $order->tickets);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'transaction_id' => 'midtrans-trx-123',
            'transaction_status' => 'settlement',
        ]);
        Mail::assertQueued(PaymentSuccessMail::class);
    }

    public function test_handle_notification_is_idempotent_for_already_paid_order(): void
    {
        Mail::fake();

        $order = Order::factory()->paid()->create();
        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $payload = [
            'order_id' => $order->order_code,
            'transaction_status' => 'settlement',
        ];

        $service->handleNotification($payload);

        // Payments table should not have new entry because paid order is ignored immediately
        $this->assertDatabaseMissing('payments', ['order_id' => $order->id]);
        Mail::assertNothingQueued();
    }

    public function test_handle_notification_cancels_order_and_releases_quota_on_expire(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $order = Order::factory()->pending()->create(['user_id' => $user->id]);
        $ticketType = TicketType::factory()->create([
            'quota' => 10,
            'sold' => 3,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 3,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $payload = [
            'order_id' => $order->order_code,
            'transaction_status' => 'expire',
        ];

        $service->handleNotification($payload);

        $this->assertSame('expired', $order->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->sold);
        Mail::assertQueued(OrderExpiredMail::class);
    }

    public function test_handle_notification_cancels_order_on_deny_or_cancel(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $order = Order::factory()->pending()->create(['user_id' => $user->id]);
        $ticketType = TicketType::factory()->create([
            'quota' => 10,
            'sold' => 2,
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 2,
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $payload = [
            'order_id' => $order->order_code,
            'transaction_status' => 'deny',
        ];

        $service->handleNotification($payload);

        $this->assertSame('failed', $order->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->sold);
        Mail::assertQueued(OrderExpiredMail::class);
    }

    public function test_expire_overdue_orders_cancels_pending_orders_older_than_grace_period(): void
    {
        Mail::fake();

        $ticketType = TicketType::factory()->create([
            'quota' => 10,
            'sold' => 2,
        ]);

        // Overdue order (expires_at is 10 minutes ago, past the 5-min grace period)
        $overdueOrder = Order::factory()->pending()->create([
            'expires_at' => now()->subMinutes(10),
        ]);
        OrderItem::factory()->create([
            'order_id' => $overdueOrder->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 2,
        ]);

        // Fresh pending order (not yet expired)
        Order::factory()->pending()->create([
            'expires_at' => now()->addMinutes(20),
        ]);

        $mockMidtrans = $this->mock(MidtransService::class);
        $service = new OrderService($mockMidtrans);

        $count = $service->expireOverdueOrders();

        $this->assertSame(1, $count);
        $this->assertSame('expired', $overdueOrder->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->sold);
    }
}
