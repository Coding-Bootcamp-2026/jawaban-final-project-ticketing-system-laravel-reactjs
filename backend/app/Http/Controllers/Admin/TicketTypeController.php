<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Models\TicketType;
use Illuminate\Http\Request;

class TicketTypeController extends Controller
{
    // GET /api/admin/ticket-types?event_id=1
    public function index(Request $request)
    {
        $ticketTypes = TicketType::with('event')
            ->when($request->event_id, fn ($query, $eventId) => $query->where('event_id', $eventId))
            ->orderBy('price')
            ->get();

        return TicketTypeResource::collection($ticketTypes);
    }

    // POST /api/admin/ticket-types
    public function store(TicketTypeRequest $request)
    {
        $ticketType = TicketType::create($request->validated());

        return (new TicketTypeResource($ticketType))->response()->setStatusCode(201);
    }

    // GET /api/admin/ticket-types/{id}
    public function show(TicketType $ticketType)
    {
        return new TicketTypeResource($ticketType->load('event'));
    }

    // PUT /api/admin/ticket-types/{id}
    public function update(TicketTypeRequest $request, TicketType $ticketType)
    {
        $ticketType->update($request->validated());

        return new TicketTypeResource($ticketType);
    }

    // DELETE /api/admin/ticket-types/{id}
    public function destroy(TicketType $ticketType)
    {
        if ($ticketType->orderItems()->exists()) {
            return response()->json([
                'message' => 'Jenis tiket sudah pernah dipesan sehingga tidak bisa dihapus.',
            ], 422);
        }

        $ticketType->delete();

        return response()->json(['message' => 'Jenis tiket berhasil dihapus.']);
    }
}
