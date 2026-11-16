<?php

namespace Tests\Unit\Models;

use App\Models\TicketType;
use PHPUnit\Framework\TestCase;

class TicketTypeModelTest extends TestCase
{
    public function test_remaining_calculates_difference_between_quota_and_sold(): void
    {
        $ticketType = new TicketType([
            'quota' => 100,
            'sold' => 40,
        ]);

        $this->assertSame(60, $ticketType->remaining());
    }

    public function test_remaining_returns_zero_when_sold_equals_or_exceeds_quota(): void
    {
        $ticketType = new TicketType([
            'quota' => 50,
            'sold' => 50,
        ]);

        $this->assertSame(0, $ticketType->remaining());

        $overSold = new TicketType([
            'quota' => 50,
            'sold' => 55,
        ]);

        $this->assertSame(0, $overSold->remaining());
    }
}
