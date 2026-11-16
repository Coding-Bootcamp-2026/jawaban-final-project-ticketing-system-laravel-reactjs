<?php

namespace Tests\Unit\Models;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserModelTest extends TestCase
{
    public function test_is_admin_returns_true_when_role_is_admin(): void
    {
        $user = new User(['role' => 'admin']);

        $this->assertTrue($user->isAdmin());
    }

    public function test_is_admin_returns_false_when_role_is_customer(): void
    {
        $user = new User(['role' => 'customer']);

        $this->assertFalse($user->isAdmin());
    }
}
