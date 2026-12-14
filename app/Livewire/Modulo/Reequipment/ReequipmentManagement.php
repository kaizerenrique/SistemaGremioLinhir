<?php

namespace App\Livewire\Modulo\Reequipment;

use App\Models\AuthProvider;
use App\Models\KillEvent;
use App\Models\Personaje;
use App\Services\Reequipment\ReequipmentAccess;
use App\Services\Reequipment\ReequipmentService;
use App\Services\Reequipment\ReequipmentValuationService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class ReequipmentManagement extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public string $requestSearch = '';

    public string $deathSearch = '';

    public array $notes = [];

    public function mount(): void
    {
        $this->authorizeManager();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage('requestsPage');
    }

    public function updatedRequestSearch(): void
    {
        $this->resetPage('requestsPage');
    }

    public function updatedDeathSearch(): void
    {
        $this->resetPage('deathsPage');
    }

    public function createForVictim(int $eventId): void
    {
        $this->authorizeManager();

        $event = KillEvent::with('victimCharacter.user.authProviders')->findOrFail($eventId);
        $character = $event->victimCharacter;
        $characterDiscordId = $character ? $this->discordUserIdForCharacter($character) : null;

        if (! $character || ! $characterDiscordId) {
            $this->dispatch('notify', [
                'message' => 'No se encontró un personaje vinculado para esta muerte.',
                'type' => 'error',
            ]);

            return;
        }

        try {
            app(ReequipmentService::class)->createRequest(
                $event->id,
                $characterDiscordId,
                $this->discordUserId(),
                Auth::id()
            );
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        $this->dispatch('notify', [
            'message' => 'Solicitud registrada para '.$character->Name.'.',
            'type' => 'success',
        ]);
    }

    public function approve(int $requestId): void
    {
        $this->authorizeManager();

        try {
            app(ReequipmentService::class)->approve(
                $requestId,
                $this->discordUserId(),
                Auth::user(),
                $this->notes[$requestId] ?? null
            );
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->notes[$requestId]);
        $this->dispatch('notify', ['message' => 'Solicitud aprobada.', 'type' => 'success']);
    }

    public function reject(int $requestId): void
    {
        $this->authorizeManager();
        $reason = trim($this->notes[$requestId] ?? '');

        if ($reason === '') {
            $this->addError("notes.$requestId", 'Indica el motivo del rechazo.');

            return;
        }

        try {
            app(ReequipmentService::class)->reject(
                $requestId,
                $this->discordUserId(),
                Auth::user(),
                $reason
            );
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->notes[$requestId]);
        $this->dispatch('notify', ['message' => 'Solicitud rechazada.', 'type' => 'success']);
    }

    public function deliver(int $requestId): void
    {
        $this->authorizeManager();

        try {
            app(ReequipmentService::class)->deliver(
                $requestId,
                $this->discordUserId(),
                Auth::user(),
                $this->notes[$requestId] ?? null
            );
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->notes[$requestId]);
        $this->dispatch('notify', ['message' => 'Entrega registrada.', 'type' => 'success']);
    }

    public function render()
    {
        $service = app(ReequipmentService::class);

        $requests = $service->allRequests(
            $this->statusFilter === 'all' ? null : $this->statusFilter,
            $this->requestSearch
        );
        $eligibleDeaths = $service->eligibleDeaths($this->deathSearch);

        $events = collect($requests->items())
            ->map(fn ($request) => $request->killEvent)
            ->merge($eligibleDeaths->items())
            ->filter();

        return view('livewire.modulo.reequipment.reequipment-management', [
            'requests' => $requests,
            'eligibleDeaths' => $eligibleDeaths,
            'stats' => $service->stats(),
            'valuations' => app(ReequipmentValuationService::class)->forEvents($events),
            'guildConfigured' => (bool) config('app.linhir_gremio_id'),
        ]);
    }

    private function authorizeManager(): void
    {
        abort_unless(app(ReequipmentAccess::class)->allows(Auth::user()), 403);
    }

    private function discordUserId(): ?string
    {
        return AuthProvider::query()
            ->where('user_id', Auth::id())
            ->where('provider', 'discord')
            ->value('provider_id');
    }

    private function discordUserIdForCharacter(Personaje $character): ?string
    {
        if ($character->discord_user_id) {
            return $character->discord_user_id;
        }

        return $character->user?->authProviders()
            ->where('provider', 'discord')
            ->value('provider_id');
    }
}
