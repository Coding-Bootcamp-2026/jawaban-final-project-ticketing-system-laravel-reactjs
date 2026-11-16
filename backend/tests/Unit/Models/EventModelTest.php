<?php

namespace Tests\Unit\Models;

use App\Models\Event;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventModelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_banner_url_returns_null_when_banner_is_null(): void
    {
        $event = new Event(['banner' => null]);

        $this->assertNull($event->bannerUrl());
    }

    public function test_banner_url_returns_url_as_is_when_it_starts_with_http(): void
    {
        $event = new Event(['banner' => 'https://example.com/banner.jpg']);

        $this->assertSame('https://example.com/banner.jpg', $event->bannerUrl());
    }

    public function test_banner_url_returns_storage_url_for_relative_path(): void
    {
        Storage::fake('public');

        $event = new Event(['banner' => 'banners/poster.jpg']);

        $this->assertSame(Storage::disk('public')->url('banners/poster.jpg'), $event->bannerUrl());
    }

    public function test_scope_published_filters_only_published_events(): void
    {
        Event::factory()->create(['status' => 'draft']);
        $published = Event::factory()->create(['status' => 'published']);

        $results = Event::published()->get();

        $this->assertCount(1, $results);
        $this->assertTrue($results->first()->is($published));
    }
}
