<?php

namespace App\Services\Reequipment;

use App\Models\KillEvent;
use App\Models\Personaje;
use App\Models\ReequipmentRequest;
use App\Models\ReequipmentRequestEvent;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ReequipmentService
{
    private const LOOKBACK_DAYS = 14;

    public function pendingAnnouncements(int $limit = 50): Collection
    {
        if (! config('app.linhir_gremio_id')) {
            return new Collection;
        }

        return KillEvent::query()
            ->where('victim_guild_id', config('app.linhir_gremio_id'))
            ->where('timestamp', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->whereNull('discord_announced_at')
            ->where(fn ($query) => $query
                ->whereNull('battle_id')
                ->orWhereHas('battle', fn ($battleQuery) => $battleQuery->whereNotNull('events_synced_at')))
            ->whereHas('victimEquipment')
            ->with(['battle', 'victimEquipment.item'])
            ->orderBy('timestamp')
            ->limit($limit)
            ->get();
    }

    public function markAnnounced(int $eventId, string $channelId, string $messageId): KillEvent
    {
        return DB::transaction(function () use ($eventId, $channelId, $messageId) {
            $event = KillEvent::query()->lockForUpdate()->findOrFail($eventId);

            if (! $this->isEligible($event)) {
                throw new DomainException('La muerte todavía no está sincronizada o no es elegible para reequipo.');
            }

            if ($event->discord_announced_at) {
                return $event;
            }

            $event->update([
                'discord_announcement_channel_id' => $channelId,
                'discord_announcement_message_id' => $messageId,
                'discord_announced_at' => now(),
            ]);

            return $event->refresh();
        });
    }

    public function createRequest(
        int $eventId,
        string $requestedForDiscordId,
        ?string $actorDiscordId,
        ?int $actorUserId = null
    ): ReequipmentRequest {
        try {
            return DB::transaction(function () use ($eventId, $requestedForDiscordId, $actorDiscordId, $actorUserId) {
                $event = KillEvent::query()
                    ->with('battle')
                    ->lockForUpdate()
                    ->findOrFail($eventId);

                if (! $this->isEligible($event)) {
                    throw new DomainException('Esta muerte no está sincronizada o no tiene equipo perdido disponible.');
                }

                if (ReequipmentRequest::query()->where('kill_event_id', $eventId)->exists()) {
                    throw new DomainException('Ya existe una solicitud para esta muerte.');
                }

                $character = Personaje::query()
                    ->where('Id_albion', $event->victim_id)
                    ->where('GuildId', config('app.linhir_gremio_id'))
                    ->where('miembro', true)
                    ->with('user.authProviders')
                    ->first();

                if (! $character) {
                    throw new DomainException('El personaje de esta muerte no pertenece a un miembro activo de Linhir.');
                }

                $characterDiscordId = $character->discord_user_id
                    ?: $character->user?->authProviders()
                        ->where('provider', 'discord')
                        ->value('provider_id');

                if (! $characterDiscordId) {
                    throw new DomainException(
                        'El personaje de esta muerte no está vinculado a una cuenta de Discord. '
                        .'Vincula tu cuenta para solicitar el reequipo.'
                    );
                }

                if ((string) $characterDiscordId !== (string) $requestedForDiscordId) {
                    throw new DomainException(
                        'Esta muerte no corresponde a tu personaje. '
                        .'Solo la persona afectada o un oficial puede solicitar el reequipo.'
                    );
                }

                $reequipmentRequest = ReequipmentRequest::create([
                    'kill_event_id' => $eventId,
                    'requested_for_discord_user_id' => $requestedForDiscordId,
                    'requested_by_discord_user_id' => $actorDiscordId,
                    'requested_by_user_id' => $actorUserId,
                    'personaje_id' => $character->id,
                    'status' => 'pending',
                ]);

                $this->recordEvent(
                    $reequipmentRequest,
                    'requested',
                    $actorDiscordId,
                    $actorUserId
                );

                return $reequipmentRequest->load(['killEvent.battle', 'killEvent.victimEquipment.item', 'personaje']);
            });
        } catch (QueryException $exception) {
            if (ReequipmentRequest::query()->where('kill_event_id', $eventId)->exists()) {
                throw new DomainException('Ya existe una solicitud para esta muerte.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * Resuelve el Discord vinculado al personaje que murió en el evento.
     */
    public function victimDiscordIdForEvent(int $eventId): ?string
    {
        $event = KillEvent::query()->find($eventId);

        if (! $event) {
            return null;
        }

        $character = Personaje::query()
            ->where('Id_albion', $event->victim_id)
            ->where('GuildId', config('app.linhir_gremio_id'))
            ->where('miembro', true)
            ->with('user.authProviders')
            ->first();

        if (! $character) {
            return null;
        }

        return $character->discord_user_id
            ?: $character->user?->authProviders()
                ->where('provider', 'discord')
                ->value('provider_id');
    }

    public function pendingRequests(): Collection
    {
        return ReequipmentRequest::query()
            ->where('status', 'pending')
            ->with(['killEvent.battle', 'killEvent.victimEquipment.item', 'personaje', 'events'])
            ->orderBy('created_at')
            ->limit(100)
            ->get();
    }

    public function allRequests(?string $status = null, ?string $search = null): LengthAwarePaginator
    {
        $search = $this->normalizeSearch($search);

        return ReequipmentRequest::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search, fn ($query) => $query->where(function ($query) use ($search) {
                $query->whereHas('personaje', fn ($characterQuery) => $characterQuery
                    ->where('Name', 'like', "%{$search}%"))
                    ->orWhereHas('killEvent', fn ($eventQuery) => $eventQuery
                        ->where('victim_name', 'like', "%{$search}%"));
            }))
            ->with(['killEvent.battle', 'killEvent.victimEquipment.item', 'personaje', 'events'])
            ->latest()
            ->paginate(15, ['*'], 'requestsPage');
    }

    public function eligibleDeaths(?string $search = null): LengthAwarePaginator
    {
        $query = config('app.linhir_gremio_id')
            ? $this->eligibleDeathsQuery($search)
            : KillEvent::query()->whereRaw('1 = 0');

        return $query
            ->with(['battle', 'victimEquipment.item', 'victimCharacter.user.authProviders'])
            ->latest('timestamp')
            ->paginate(15, ['*'], 'deathsPage');
    }

    /**
     * Totales usados por la ficha de estadísticas de la gestión de reequipos.
     */
    public function stats(): array
    {
        $counts = ReequipmentRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) ($counts['pending'] ?? 0),
            'approved' => (int) ($counts['approved'] ?? 0),
            'delivered' => (int) ($counts['delivered'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'total' => (int) $counts->sum(),
            'pending_deaths' => config('app.linhir_gremio_id')
                ? $this->eligibleDeathsQuery()->count()
                : 0,
        ];
    }

    public function approve(
        int $requestId,
        ?string $actorDiscordId,
        ?User $actorUser,
        ?string $notes = null
    ): ReequipmentRequest {
        return DB::transaction(function () use ($requestId, $actorDiscordId, $actorUser, $notes) {
            $request = ReequipmentRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->status !== 'pending') {
                throw new DomainException('Solo se pueden aprobar solicitudes pendientes.');
            }

            $request->update([
                'status' => 'approved',
                'reviewed_by_discord_user_id' => $actorDiscordId,
                'reviewed_by_user_id' => $actorUser?->id,
                'review_notes' => $notes,
                'reviewed_at' => now(),
            ]);

            $this->recordEvent($request, 'approved', $actorDiscordId, $actorUser?->id, $notes);

            return $request->refresh();
        });
    }

    public function reject(
        int $requestId,
        ?string $actorDiscordId,
        ?User $actorUser,
        string $reason
    ): ReequipmentRequest {
        return DB::transaction(function () use ($requestId, $actorDiscordId, $actorUser, $reason) {
            $request = ReequipmentRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->status !== 'pending') {
                throw new DomainException('Solo se pueden rechazar solicitudes pendientes.');
            }

            $request->update([
                'status' => 'rejected',
                'reviewed_by_discord_user_id' => $actorDiscordId,
                'reviewed_by_user_id' => $actorUser?->id,
                'review_notes' => $reason,
                'reviewed_at' => now(),
            ]);

            $this->recordEvent($request, 'rejected', $actorDiscordId, $actorUser?->id, $reason);

            return $request->refresh();
        });
    }

    public function deliver(
        int $requestId,
        ?string $actorDiscordId,
        ?User $actorUser,
        ?string $notes = null
    ): ReequipmentRequest {
        return DB::transaction(function () use ($requestId, $actorDiscordId, $actorUser, $notes) {
            $request = ReequipmentRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->status !== 'approved') {
                throw new DomainException('Solo se pueden marcar como entregadas las solicitudes aprobadas.');
            }

            $request->update([
                'status' => 'delivered',
                'delivered_by_discord_user_id' => $actorDiscordId,
                'delivered_by_user_id' => $actorUser?->id,
                'delivery_notes' => $notes,
                'delivered_at' => now(),
            ]);

            $this->recordEvent($request, 'delivered', $actorDiscordId, $actorUser?->id, $notes);

            return $request->refresh();
        });
    }

    private function eligibleDeathsQuery(?string $search = null): Builder
    {
        $search = $this->normalizeSearch($search);

        return KillEvent::query()
            ->where('victim_guild_id', config('app.linhir_gremio_id'))
            ->where('timestamp', '>=', now()->subDays(self::LOOKBACK_DAYS))
            ->where(fn ($query) => $query
                ->whereNull('battle_id')
                ->orWhereHas('battle', fn ($battleQuery) => $battleQuery->whereNotNull('events_synced_at')))
            ->whereHas('victimEquipment')
            ->whereDoesntHave('reequipmentRequest')
            ->whereHas('victimCharacter', fn ($query) => $query
                ->where('GuildId', config('app.linhir_gremio_id'))
                ->where('miembro', true)
                ->where(function ($characterQuery) {
                    $characterQuery->whereNotNull('discord_user_id')
                        ->orWhereHas('user.authProviders', fn ($providerQuery) => $providerQuery
                            ->where('provider', 'discord'));
                }))
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('victim_name', 'like', "%{$search}%")
                ->orWhereHas('victimCharacter', fn ($characterQuery) => $characterQuery
                    ->where('Name', 'like', "%{$search}%"))));
    }

    private function normalizeSearch(?string $search): ?string
    {
        $search = trim((string) $search);

        return $search === '' ? null : $search;
    }

    private function isEligible(KillEvent $event): bool
    {
        $guildId = config('app.linhir_gremio_id');

        $battleReady = $event->battle_id === null || $event->battle?->events_synced_at !== null;

        return is_string($guildId)
            && $guildId !== ''
            && is_string($event->victim_guild_id)
            && $event->victim_guild_id === $guildId
            && $battleReady
            && $event->victimEquipment()->exists();
    }

    private function recordEvent(
        ReequipmentRequest $request,
        string $action,
        ?string $actorDiscordId,
        ?int $actorUserId,
        ?string $notes = null
    ): void {
        ReequipmentRequestEvent::create([
            'reequipment_request_id' => $request->id,
            'action' => $action,
            'actor_discord_user_id' => $actorDiscordId,
            'actor_user_id' => $actorUserId,
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }
}
