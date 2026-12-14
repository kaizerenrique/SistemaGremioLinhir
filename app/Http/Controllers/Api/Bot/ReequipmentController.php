<?php

namespace App\Http\Controllers\Api\Bot;

use App\Http\Controllers\Controller;
use App\Models\KillEvent;
use App\Services\Reequipment\ReequipmentAccess;
use App\Services\Reequipment\ReequipmentService;
use App\Services\Reequipment\ReequipmentValuationService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReequipmentController extends Controller
{
    public function __construct(
        private ReequipmentService $reequipmentService,
        private ReequipmentAccess $reequipmentAccess,
        private ReequipmentValuationService $valuationService,
    ) {}

    public function pendingAnnouncements(): JsonResponse
    {
        if (! config('app.linhir_gremio_id')) {
            return response()->json(['message' => 'El gremio Linhir no está configurado.'], 503);
        }

        $events = $this->reequipmentService->pendingAnnouncements();
        $valuations = $this->valuationService->forEvents($events);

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
                'estimated_value' => $this->valuationPayload($valuations[$event->id] ?? null),
                'equipment' => $this->equipmentPayload($event, $valuations[$event->id] ?? null),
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
            'actor_is_officer' => 'sometimes|boolean',
        ]);

        $actorId = $validated['actor_discord_user_id'];
        $actorIsOfficer = $this->isOfficer($request, $actorId, 'actor_is_officer');

        $requestedFor = $validated['requested_for_discord_user_id'] ?? null;
        $victimDiscordId = null;

        if ($requestedFor === null) {
            // Se resuelve el Discord vinculado al personaje fallecido para poder
            // distinguir una solicitud propia de una gestión de oficial.
            $victimDiscordId = $this->reequipmentService->victimDiscordIdForEvent($validated['event_id']);

            if ($victimDiscordId !== null) {
                $requestedFor = $victimDiscordId;
            } elseif ($actorIsOfficer) {
                return response()->json([
                    'message' => 'El personaje de esta muerte no está vinculado a una cuenta de Discord. '
                        .'Pide al miembro que vincule su cuenta e inténtalo de nuevo.',
                ], 409);
            } else {
                $requestedFor = $actorId;
            }
        }

        if ($requestedFor !== $actorId && ! $actorIsOfficer) {
            return response()->json([
                'message' => 'Esta muerte no corresponde a tu personaje. '
                    .'Solo la persona afectada o un oficial puede solicitar el reequipo.',
            ], 403);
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
            'reviewer_is_officer' => 'sometimes|boolean',
        ]);

        if (! $this->isOfficer($request, $validated['reviewer_discord_user_id'], 'reviewer_is_officer')) {
            return response()->json(['message' => 'No tienes permiso para revisar solicitudes de reequipo.'], 403);
        }

        $requests = $this->reequipmentService->pendingRequests();
        $valuations = $this->valuationService->forEvents($requests->pluck('killEvent')->filter());

        return response()->json([
            'success' => true,
            'requests' => $requests,
            'valuations' => $requests
                ->mapWithKeys(fn ($item) => [
                    $item->id => $this->valuationPayload($valuations[$item->kill_event_id] ?? null),
                ])
                ->filter()
                ->all(),
        ]);
    }

    public function approve(Request $request, int $requestId): JsonResponse
    {
        $validated = $request->validate([
            'actor_discord_user_id' => 'required|string|max:32',
            'notes' => 'nullable|string|max:2000',
            'actor_is_officer' => 'sometimes|boolean',
        ]);

        if (! $this->isOfficer($request, $validated['actor_discord_user_id'], 'actor_is_officer')) {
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
            'actor_is_officer' => 'sometimes|boolean',
        ]);

        if (! $this->isOfficer($request, $validated['actor_discord_user_id'], 'actor_is_officer')) {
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
            'actor_is_officer' => 'sometimes|boolean',
        ]);

        if (! $this->isOfficer($request, $validated['actor_discord_user_id'], 'actor_is_officer')) {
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

    /**
     * @param  array<string, mixed>|null  $valuation
     * @return array<int, array<string, mixed>>
     */
    private function equipmentPayload(KillEvent $event, ?array $valuation): array
    {
        $priceLookup = collect($valuation['items'] ?? [])
            ->keyBy(fn ($item) => $item['item_type'].'|'.$item['quality']);

        return $event->victimEquipment->map(function ($equipment) use ($priceLookup) {
            $price = $priceLookup->get($equipment->item_type.'|'.max(1, (int) $equipment->quality));

            return [
                'slot' => $equipment->slot,
                'item_type' => $equipment->item_type,
                'name' => $equipment->item?->display_name ?? $equipment->item_type,
                'count' => $equipment->count,
                'quality' => $equipment->quality,
                'image_url' => $equipment->item?->image_url,
                'unit_price' => $price['unit_price'] ?? null,
                'line_total' => $price['line_total'] ?? null,
                'price_source' => $price['source'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>|null  $valuation
     * @return array<string, mixed>|null
     */
    private function valuationPayload(?array $valuation): ?array
    {
        if (! $valuation || $valuation['total'] === null) {
            return null;
        }

        return [
            'total' => $valuation['total'],
            'currency' => $valuation['currency'],
            'method' => $valuation['method'],
            'basis' => $valuation['basis'],
            'confidence' => $valuation['confidence'],
            'priced_items' => $valuation['priced_items'],
            'unpriced_items' => $valuation['unpriced_items'],
        ];
    }

    private function isOfficer(Request $request, string $discordUserId, string $flag): bool
    {
        return $request->boolean($flag) || $this->reequipmentAccess->allowsDiscordId($discordUserId);
    }
}
