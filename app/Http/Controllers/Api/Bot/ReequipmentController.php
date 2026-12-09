<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use App\Models\KillEvent;
use App\Services\Reequipment\ReequipmentService;
use App\Traits\DiscordRoleChecker;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReequipmentController extends Controller
{
    use DiscordRoleChecker;

    public function __construct(private ReequipmentService $reequipmentService) {}

    public function pendingAnnouncements(): JsonResponse
    {
        if (! config('app.linhir_gremio_id')) {
            return response()->json(['message' => 'El gremio Linhir no está configurado.'], 503);
        }

        $events = $this->reequipmentService->pendingAnnouncements();

        return response()->json([
            'success' => true,
            'events' => $events->map(fn (KillEvent $event) => [
                'event_id' => $event->id,
                'battle_id' => $event->battle_id,
                'victim_guild_id' => $event->victim_guild_id,
                'victim_id' => $event->victim_id,
                'victim_name' => $event->victim_name,
                'timestamp' => $event->timestamp?->toIso8601String(),
                'kill_area' => $event->kill_area,
                'battle_url' => $event->battle_id
                    ? route('battles.show', ['id' => $event->battle_id])
                    : null,
                'equipment' => $event->victimEquipment->map(fn ($equipment) => [
                    'slot' => $equipment->slot,
                    'item_type' => $equipment->item_type,
                    'name' => $equipment->item?->display_name ?? $equipment->item_type,
                    'count' => $equipment->count,
                    'quality' => $equipment->quality,
                    'image_url' => $equipment->item?->image_url,
                ])->values(),
            ])->values(),
        ]);
    }

    public function markAnnounced(Request $request, int $eventId): JsonResponse
    {
        $validated = $request->validate([
            'channel_id' => 'required|string|max:32',
            'message_id' => 'required|string|max:32',
        ]);

        try {
            $event = $this->reequipmentService->markAnnounced(
                $eventId,
                $validated['channel_id'],
                $validated['message_id']
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'event_id' => $event->id,
            'announced_at' => $event->discord_announced_at?->toIso8601String(),
        ]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => 'required|integer',
            'actor_discord_user_id' => 'required|string|max:32',
            'requested_for_discord_user_id' => 'nullable|string|max:32',
        ]);

        $actorId = $validated['actor_discord_user_id'];
        $actorIsOfficer = $this->isOfficer($actorId, 'manage_reequipments');

        $requestedFor = $validated['requested_for_discord_user_id'] ?? null;

        if ($requestedFor === null) {
            // Si un oficial pulsa el botón sin indicar a quién corresponde,
            // se resuelve el Discord vinculado al personaje fallecido.
            $requestedFor = $actorIsOfficer
                ? ($this->reequipmentService->victimDiscordIdForEvent($validated['event_id']) ?? $actorId)
                : $actorId;
        }

        if ($requestedFor !== $actorId && ! $actorIsOfficer) {
            return response()->json(['message' => 'No tienes permiso para solicitar en nombre de otro miembro.'], 403);
        }

        try {
            $reequipmentRequest = $this->reequipmentService->createRequest(
                $validated['event_id'],
                $requestedFor,
                $actorId
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Solicitud de reequipo registrada.',
            'request' => $reequipmentRequest,
        ], 201);
    }

    public function pendingRequests(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reviewer_discord_user_id' => 'required|string|max:32',
        ]);

        if (! $this->isOfficer($validated['reviewer_discord_user_id'], 'manage_reequipments')) {
            return response()->json(['message' => 'No tienes permiso para revisar solicitudes de reequipo.'], 403);
        }

        return response()->json([
            'success' => true,
            'requests' => $this->reequipmentService->pendingRequests(),
        ]);
    }

    public function approve(Request $request, int $requestId): JsonResponse
    {
        $validated = $request->validate([
            'actor_discord_user_id' => 'required|string|max:32',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (! $this->isOfficer($validated['actor_discord_user_id'], 'manage_reequipments')) {
            return response()->json(['message' => 'No tienes permiso para aprobar solicitudes de reequipo.'], 403);
        }

        try {
            $updated = $this->reequipmentService->approve(
                $requestId,
                $validated['actor_discord_user_id'],
                null,
                $validated['notes'] ?? null
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['success' => true, 'request' => $updated]);
    }

    public function reject(Request $request, int $requestId): JsonResponse
    {
        $validated = $request->validate([
            'actor_discord_user_id' => 'required|string|max:32',
            'reason' => 'required|string|max:2000',
        ]);

        if (! $this->isOfficer($validated['actor_discord_user_id'], 'manage_reequipments')) {
            return response()->json(['message' => 'No tienes permiso para rechazar solicitudes de reequipo.'], 403);
        }

        try {
            $updated = $this->reequipmentService->reject(
                $requestId,
                $validated['actor_discord_user_id'],
                null,
                $validated['reason']
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['success' => true, 'request' => $updated]);
    }

    public function deliver(Request $request, int $requestId): JsonResponse
    {
        $validated = $request->validate([
            'actor_discord_user_id' => 'required|string|max:32',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (! $this->isOfficer($validated['actor_discord_user_id'], 'manage_reequipments')) {
            return response()->json(['message' => 'No tienes permiso para confirmar entregas de reequipo.'], 403);
        }

        try {
            $updated = $this->reequipmentService->deliver(
                $requestId,
                $validated['actor_discord_user_id'],
                null,
                $validated['notes'] ?? null
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json(['success' => true, 'request' => $updated]);
    }
}
