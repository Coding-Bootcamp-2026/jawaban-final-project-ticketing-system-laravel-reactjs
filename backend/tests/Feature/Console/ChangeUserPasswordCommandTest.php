<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangeUserPasswordCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_fails_when_user_email_not_found(): void
    {
        $this->artisan('user:password notfound@example.com')
            ->expectsOutput('Akun tidak ditemukan.')
            ->assertFailed();
    }

    public function test_changes_user_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'oldpassword',
        ]);
        $user->createToken('test-token');

        $this->artisan('user:password user@example.com')
            ->expectsQuestion("Password baru untuk {$user->email}", 'newsecretpassword')
            ->expectsOutput('Password berhasil diganti.')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('newsecretpassword', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
