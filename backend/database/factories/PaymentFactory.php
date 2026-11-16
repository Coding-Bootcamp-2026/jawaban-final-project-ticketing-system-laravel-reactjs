<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'transaction_id' => (string) Str::uuid(),
            'payment_type' => 'bank_transfer',
            'transaction_status' => 'settlement',
            'raw_response' => [
                'transaction_status' => 'settlement',
                'status_code' => '200',
            ],
        ];
    }
}
