<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class EventTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_public_can_list_published_events(): void
    {
        $publishedEvent = Event::factory()->published()->create(['title' => 'Konser Rock 2026']);
        TicketType::factory()->create(['event_id' => $publishedEvent->id]);

        $draftEvent = Event::factory()->draft()->create(['title' => 'Draft Festival']);

        $response = $this->getJson('/api/events');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publishedEvent->id)
            ->assertJsonPath('data.0.title', 'Konser Rock 2026');
    }

    public function test_public_can_filter_events_by_search_keyword(): void
    {
        Event::factory()->published()->create(['title' => 'Jazz Night']);
        Event::factory()->published()->create(['title' => 'Rock Festival', 'venue' => 'Gelora']);

        $response = $this->getJson('/api/events?search=Jazz');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Jazz Night');
    }

    public function test_public_can_view_published_event_by_slug(): void
    {
        $event = Event::factory()->published()->create(['slug' => 'tech-summit-2026']);
        TicketType::factory()->create(['event_id' => $event->id]);

        $response = $this->getJson('/api/events/tech-summit-2026');

        $response->assertOk()
            ->assertJsonPath('data.id', $event->id)
            ->assertJsonPath('data.slug', 'tech-summit-2026')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'title',
                    'slug',
                    'description',
                    'venue',
                    'start_at',
                    'ticket_types',
                ],
            ]);
    }

    public function test_public_cannot_view_draft_event(): void
    {
        Event::factory()->draft()->create(['slug' => 'hidden-draft']);

        $response = $this->getJson('/api/events/hidden-draft');

        $response->assertNotFound();
    }
}
