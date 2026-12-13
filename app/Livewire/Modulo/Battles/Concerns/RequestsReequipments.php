<?php

namespace App\Livewire\Modulo\Battles\Concerns;

use App\Models\AuthProvider;
use App\Models\Personaje;
use App\Services\Reequipment\ReequipmentAccess;
use App\Services\Reequipment\ReequipmentService;
use DomainException;
use Illuminate\Support\Facades\Auth;

trait RequestsReequipments
{
    public ?string $reequipmentMessage = null;

    public ?string $reequipmentError = null;

    public function requestReequipment(int $eventId): void
    {
        $this->reequipmentMessage = null;
        $this->reequipmentError = null;

        $service = app(ReequipmentService::class);
        $actorDiscordId = $this->currentDiscordUserId();
        $canManage = app(ReequipmentAccess::class)->allows(Auth::user());

        try {
            $victimDiscordId = $service->victimDiscordIdForEvent($eventId);

            if ($victimDiscordId === null) {
                throw new DomainException(
                    'El personaje de esta muerte no está vinculado a una cuenta de Discord.'
                );
            }

            if (! $canManage && (string) $victimDiscordId !== (string) $actorDiscordId) {
                throw new DomainException(
                    'Esta muerte no corresponde a tu personaje. '
                    .'Solo la persona afectada o un oficial puede solicitar el reequipo.'
                );
            }

            $service->createRequest($eventId, $victimDiscordId, $actorDiscordId, Auth::id());
            $this->reequipmentMessage = 'Solicitud de reequipo registrada.';
        } catch (DomainException $exception) {
            $this->reequipmentError = $exception->getMessage();
        }

        $this->refreshLinhirLosses();
    }

    protected function decorateLinhirLosses(): void
    {
        $canManage = app(ReequipmentAccess::class)->allows(Auth::user());
        $actorDiscordId = $this->currentDiscordUserId();

        foreach ($this->linhirLosses as &$player) {
            foreach ($player['deaths_detail'] as &$death) {
                $death['can_request'] = $death['request_status'] === null
                    && $death['is_linked']
                    && ($death['has_equipment'] ?? false)
                    && ($canManage || (
                        $actorDiscordId !== null
                        && (string) $death['discord_user_id'] === (string) $actorDiscordId
                    ));
            }
            unset($death);
        }
        unset($player);
    }

    protected function currentDiscordUserId(): ?string
    {
        if (! Auth::check()) {
            return null;
        }

        $discordId = AuthProvider::query()
            ->where('user_id', Auth::id())
            ->where('provider', 'discord')
            ->value('provider_id');

        return $discordId ?: Personaje::query()
            ->where('user_id', Auth::id())
            ->whereNotNull('discord_user_id')
            ->value('discord_user_id');
    }

    abstract protected function refreshLinhirLosses(): void;
}
