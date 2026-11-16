<?php

namespace Tests\Feature\Admin;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_cannot_access_admin_events(): void
    {
        $customer = User::factory()->customer()->create();

        $response = $this->actingAs($customer)->getJson('/api/admin/events');

        $response->assertForbidden();
    }

    public function test_admin_can_list_all_events(): void
    {
        $admin = User::factory()->admin()->create();
        Event::factory()->count(3)->create();

        $response = $this->actingAs($admin)->getJson('/api/admin/events');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_admin_can_create_event_with_banner(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $file = UploadedFile::fake()->image('poster.jpg', 600, 400);

        $payload = [
            'title' => 'Festival Musik Tahunan',
            'description' => 'Konser akbar tahunan',
            'venue' => 'Stadion Utama',
            'start_at' => '2026-12-01 19:00:00',
            'status' => 'published',
            'banner' => $file,
        ];

        $response = $this->actingAs($admin)->postJson('/api/admin/events', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Festival Musik Tahunan');

        $this->assertDatabaseHas('events', [
            'title' => 'Festival Musik Tahunan',
            'venue' => 'Stadion Utama',
            'status' => 'published',
        ]);

        $event = Event::where('title', 'Festival Musik Tahunan')->first();
        $this->assertNotNull($event->banner);
        Storage::disk('public')->assertExists($event->banner);
    }

    public function test_admin_can_update_event(): void
    {
        $admin = User::factory()->admin()->create();
        $event = Event::factory()->create([
            'title' => 'Nama Lama',
            'status' => 'draft',
        ]);

        $payload = [
            'title' => 'Nama Baru Yang Keren',
            'description' => 'Deskripsi baru',
            'venue' => 'Venue Baru',
            'start_at' => '2026-11-20 18:00:00',
            'status' => 'published',
        ];

        $response = $this->actingAs($admin)->putJson('/api/admin/events/'.$event->id, $payload);

        $response->assertOk()
            ->assertJsonPath('data.title', 'Nama Baru Yang Keren')
            ->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Nama Baru Yang Keren',
            'status' => 'published',
        ]);
    }

    public function test_admin_can_delete_event(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $bannerPath = 'banners/old-banner.jpg';
        Storage::disk('public')->put($bannerPath, 'fake-image-content');

        $event = Event::factory()->create(['banner' => $bannerPath]);

        $response = $this->actingAs($admin)->deleteJson('/api/admin/events/'.$event->id);

        $response->assertOk()
            ->assertJson(['message' => 'Event berhasil dihapus.']);

        $this->assertModelMissing($event);
        Storage::disk('public')->assertMissing($bannerPath);
    }
}
