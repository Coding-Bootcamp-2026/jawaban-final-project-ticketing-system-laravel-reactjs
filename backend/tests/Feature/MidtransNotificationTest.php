<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MidtransNotificationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_webhook_rejects_payload_with_invalid_signature(): void
    {
        Config::set('midtrans.server_key', 'test-server-key');

        $response = $this->postJson('/api/midtrans/notification', [
            'order_id' => 'INV-20261105-TEST01',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'signature_key' => 'wrong-signature',
        ]);

        $response->assertForbidden()
            ->assertJson(['message' => 'Signature tidak valid.']);
    }

    public function test_webhook_processes_valid_settlement_notification(): void
    {
        Mail::fake();

        $serverKey = 'test-server-key-xyz';
        Config::set('midtrans.server_key', $serverKey);

        $user = User::factory()->create();
        $order = Order::factory()->pending()->create([
            'user_id' => $user->id,
            'total' => 100_000,
        ]);
        $ticketType = TicketType::factory()->create();
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'qty' => 1,
        ]);

        $statusCode = '200';
        $grossAmount = '100000.00';
        $signature = hash('sha512', $order->order_code.$statusCode.$grossAmount.$serverKey);

        $response = $this->postJson('/api/midtrans/notification', [
            'order_id' => $order->order_code,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_id' => 'midtrans-trx-999',
            'payment_type' => 'qris',
            'transaction_status' => 'settlement',
        ]);

        $response->assertOk()
            ->assertJson(['message' => 'OK']);

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'transaction_id' => 'midtrans-trx-999',
            'transaction_status' => 'settlement',
        ]);
    }
}
