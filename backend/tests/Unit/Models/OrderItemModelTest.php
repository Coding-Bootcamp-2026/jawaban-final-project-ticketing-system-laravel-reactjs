<?php

namespace Tests\Unit\Models;

use App\Models\OrderItem;
use PHPUnit\Framework\TestCase;

class OrderItemModelTest extends TestCase
{
    public function test_subtotal_calculates_price_multiplied_by_quantity(): void
    {
        $item = new OrderItem([
            'price' => 75_000,
            'qty' => 3,
        ]);

        $this->assertSame(225_000, $item->subtotal());
    }
}
