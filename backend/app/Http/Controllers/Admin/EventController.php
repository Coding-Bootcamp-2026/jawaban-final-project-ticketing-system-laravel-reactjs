<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventController extends Controller
{
    // GET /api/admin/events
    public function index()
    {
        $events = Event::query()
            // withSum: hitung total kolom di relasi tanpa me-load semua datanya
            ->withSum('ticketTypes as tickets_sold', 'sold')
            ->withSum('ticketTypes as tickets_quota', 'quota')
            ->latest()
            ->get();

        return EventResource::collection($events);
    }

    // POST /api/admin/events (multipart/form-data karena ada upload banner)
    public function store(EventRequest $request)
    {
        $data = $request->validated();
        $data['slug'] = $this->uniqueSlug($data['title']);

        if ($request->hasFile('banner')) {
            // Simpan ke storage/app/public/banners, hasilnya path: banners/xxxx.jpg
            $data['banner'] = $request->file('banner')->store('banners', 'public');
        }

        $event = Event::create($data);

        return (new EventResource($event))->response()->setStatusCode(201);
    }

    // GET /api/admin/events/{id}
    public function show(Event $event)
    {
        return new EventResource($event->load('ticketTypes'));
    }

    // PUT /api/admin/events/{id}
    // Catatan: upload file + PUT tidak didukung PHP, jadi dari React kirim
    // POST dengan field _method=PUT (method spoofing Laravel).
    public function update(EventRequest $request, Event $event)
    {
        $data = $request->validated();

        if ($request->hasFile('banner')) {
            $this->deleteBanner($event);
            $data['banner'] = $request->file('banner')->store('banners', 'public');
        } else {
            unset($data['banner']); // banner lama tetap dipakai
        }

        // Slug sengaja tidak diubah agar link event yang sudah dibagikan tetap berfungsi
        $event->update($data);

        return new EventResource($event->load('ticketTypes'));
    }

    // DELETE /api/admin/events/{id}
    public function destroy(Event $event)
    {
        if ($event->ticketTypes()->whereHas('orderItems')->exists()) {
            return response()->json([
                'message' => 'Event sudah memiliki transaksi sehingga tidak bisa dihapus. Ubah status menjadi draft.',
            ], 422);
        }

        $this->deleteBanner($event);
        $event->delete(); // ticket_types ikut terhapus (cascadeOnDelete)

        return response()->json(['message' => 'Event berhasil dihapus.']);
    }

    // "Konser Musik" -> "konser-musik", jika sudah dipakai -> "konser-musik-2"
    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $i = 2;

        while (Event::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function deleteBanner(Event $event): void
    {
        // Banner dari seeder berupa URL internet, tidak perlu dihapus
        if ($event->banner && ! Str::startsWith($event->banner, 'http')) {
            Storage::disk('public')->delete($event->banner);
        }
    }
}
