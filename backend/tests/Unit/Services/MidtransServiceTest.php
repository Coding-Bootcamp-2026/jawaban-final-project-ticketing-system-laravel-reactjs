<?php

namespace Tests\Unit\Services;

use App\Services\MidtransService;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class MidtransServiceTest extends TestCase
{
    public function test_is_valid_signature_returns_true_for_valid_payload(): void
    {
        $serverKey = 'SB-Mid-server-test-key';
        Config::set('midtrans.server_key', $serverKey);

        $service = new MidtransService;

        $orderId = 'INV-20261105-ABCDEF';
        $statusCode = '200';
        $grossAmount = '150000.00';
        $signature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        $payload = [
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
        ];

        $this->assertTrue($service->isValidSignature($payload));
    }

    public function test_is_valid_signature_returns_false_for_invalid_signature(): void
    {
        $serverKey = 'SB-Mid-server-test-key';
        Config::set('midtrans.server_key', $serverKey);

        $service = new MidtransService;

        $payload = [
            'order_id' => 'INV-20261105-ABCDEF',
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'signature_key' => 'invalid-signature-hash',
        ];

        $this->assertFalse($service->isValidSignature($payload));
    }

    public function test_is_valid_signature_returns_false_when_signature_is_missing(): void
    {
        Config::set('midtrans.server_key', 'SB-Mid-server-test-key');

        $service = new MidtransService;

        $payload = [
            'order_id' => 'INV-20261105-ABCDEF',
            'status_code' => '200',
            'gross_amount' => '150000.00',
        ];

        $this->assertFalse($service->isValidSignature($payload));
    }
}
