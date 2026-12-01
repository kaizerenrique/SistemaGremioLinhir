<?php

namespace App\Livewire\Modulo\Eventos;

use App\Jobs\SendSecretSantaMessages;
use App\Models\GuildEvent;
use App\Models\GuildEventParticipant;
use App\Models\Personaje;
use App\Services\Discord\DiscordGuildMemberService;
use App\Services\Discord\NotificationService;
use App\Services\Guild\SecretSantaAssignmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class EventsIndex extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $eventName = '';

    public string $description = '';

    public string $draftDescription = '';

    public string $memberSearch = '';

    public string $discordMembersError = '';

    /** @var array<int, array{user_id:string, username:string, nickname:string, is_bot:bool, character_name:string, personaje_id:int|null}> */
    public array $availableMembers = [];

    /** @var array<int, string> */
    public array $selectedParticipants = [];

    /** @var array<string, string> */
    public array $participantNames = [];

    /** @var array<string, mixed> */
    public array $participantImages = [];

    #[Locked]
    public ?int $previewEventId = null;

    public function mount(DiscordGuildMemberService $discordMembers): void
    {
        $this->authorizeAdministrator();
        $this->eventName = 'Amigo secreto de Navidad '.now()->year;
        $this->loadDiscordMembers($discordMembers);
    }

    public function render()
    {
        $this->authorizeAdministrator();

        $allMembers = collect($this->availableMembers);
        $search = mb_strtolower(trim($this->memberSearch));
        $members = $allMembers
            ->filter(fn (array $member) => $search === ''
                || str_contains(mb_strtolower($member['character_name']), $search)
                || str_contains(mb_strtolower($member['nickname']), $search)
                || str_contains(mb_strtolower($member['username']), $search))
            ->sortBy(fn (array $member) => mb_strtolower($member['character_name']))
            ->values();
        $selectedMembers = $allMembers
            ->whereIn('user_id', array_map('strval', $this->selectedParticipants))
            ->sortBy(fn (array $member) => mb_strtolower($member['character_name']))
            ->values();

        return view('livewire.modulo.eventos.events-index', [
            'members' => $members,
            'selectedMembers' => $selectedMembers,
            'events' => GuildEvent::withCount('participants')->latest()->paginate(20),
            'previewEvent' => $this->previewEventId
                ? GuildEvent::with('participants')->find($this->previewEventId)
                : null,
            'adminDiscordLinked' => auth()->user()->authProviders()
                ->where('provider', 'discord')
                ->exists(),
        ]);
    }

    public function updatedSelectedParticipants(): void
    {
        $members = collect($this->availableMembers)->keyBy('user_id');
        foreach (array_map('strval', $this->selectedParticipants) as $discordUserId) {
            $member = $members->get($discordUserId);
            if ($member && ! array_key_exists($discordUserId, $this->participantNames)) {
                $this->participantNames[$discordUserId] = $member['character_name'];
            }
        }
    }

    public function refreshMembers(DiscordGuildMemberService $discordMembers): void
    {
        $this->authorizeAdministrator();
        $this->loadDiscordMembers($discordMembers, true);
    }

    public function generate(
        DiscordGuildMemberService $discordMembers,
        SecretSantaAssignmentService $assignmentService
    ): void {
        $this->authorizeAdministrator();
        $this->validate([
            'eventName' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:1400'],
            'selectedParticipants' => ['required', 'array', 'min:2'],
            'selectedParticipants.*' => ['required', 'string', 'distinct'],
        ]);

        $selectedIds = array_values(array_map('strval', $this->selectedParticipants));
        if (count(array_unique($selectedIds)) !== count($selectedIds)) {
            throw ValidationException::withMessages([
                'selectedParticipants' => 'No se puede incluir dos veces la misma cuenta de Discord.',
            ]);
        }

        try {
            $serverMembers = collect($discordMembers->allMembers(refresh: true))
                ->where('is_bot', false)
                ->keyBy('user_id');
        } catch (\RuntimeException) {
            throw ValidationException::withMessages([
                'selectedParticipants' => 'No se pudieron verificar los miembros de Discord. Vuelve a cargar la lista e inténtalo otra vez.',
            ]);
        }

        if (collect($selectedIds)->contains(fn (string $id) => ! $serverMembers->has($id))) {
            throw ValidationException::withMessages([
                'selectedParticipants' => 'Algunos participantes ya no pertenecen al servidor de Discord. Actualiza la lista y vuelve a seleccionar.',
            ]);
        }

        $participantRules = [];
        foreach ($selectedIds as $discordUserId) {
            $participantRules["participantNames.{$discordUserId}"] = ['required', 'string', 'max:120'];
            $participantRules["participantImages.{$discordUserId}"] = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        }
        $this->validate($participantRules);

        $charactersByDiscordId = Personaje::whereIn('discord_user_id', $selectedIds)
            ->orderByDesc('miembro')
            ->orderBy('id')
            ->get(['id', 'Name', 'discord_user_id'])
            ->groupBy('discord_user_id');

        $participants = [];
        foreach ($selectedIds as $discordUserId) {
            $characterName = trim($this->participantNames[$discordUserId]);
            $characters = $charactersByDiscordId->get($discordUserId, collect());
            $character = $characters->first(
                fn (Personaje $personaje) => mb_strtolower($personaje->Name) === mb_strtolower($characterName)
            ) ?? ($characters->count() === 1 ? $characters->first() : null);

            $participants[] = [
                'id' => $discordUserId,
                'Name' => $characterName,
                'discord_user_id' => $discordUserId,
                'personaje_id' => $character?->id,
            ];
        }

        try {
            $assignments = $assignmentService->generate($participants);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'selectedParticipants' => $exception->getMessage(),
            ]);
        }

        $storedImagePaths = [];
        $shareTokens = [];
        foreach ($selectedIds as $discordUserId) {
            $shareTokens[$discordUserId] = Str::random(64);
        }

        try {
            foreach ($selectedIds as $discordUserId) {
                $path = $this->participantImages[$discordUserId]->store('secret-santa/coffers', 'local');
                if (! is_string($path)) {
                    throw ValidationException::withMessages([
                        "participantImages.{$discordUserId}" => 'No se pudo guardar la imagen del cofre. Vuelve a cargarla.',
                    ]);
                }
                $storedImagePaths[$discordUserId] = $path;
            }

            $assignments = array_map(function (array $assignment) use ($storedImagePaths, $shareTokens): array {
                $discordUserId = $assignment['participant_discord_user_id'];
                $assignment['location_image_path'] = $storedImagePaths[$assignment['participant_discord_user_id']];
                $assignment['share_token'] = $shareTokens[$discordUserId];
                $assignment['share_token_hash'] = hash('sha256', $shareTokens[$discordUserId]);

                return $assignment;
            }, $assignments);

            $event = DB::transaction(function () use ($assignments): GuildEvent {
                $event = GuildEvent::create([
                    'type' => 'secret_santa',
                    'name' => $this->eventName,
                    'description' => $this->description,
                    'created_by' => auth()->id(),
                    'status' => 'draft',
                    'admin_notification_status' => 'pending',
                ]);

                $event->participants()->createMany($assignments);

                return $event;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete(array_values($storedImagePaths));
            throw $exception;
        }

        $this->previewEventId = $event->id;
        $this->draftDescription = $event->description ?? '';
        $this->reset('description', 'selectedParticipants', 'participantNames', 'participantImages');
        $this->resetValidation();
        $this->dispatch('notify', [
            'message' => 'Sorteo generado. Revisa las asignaciones y las imágenes antes de enviar los mensajes.',
            'type' => 'success',
        ]);
    }

    public function review(int $eventId): void
    {
        $this->authorizeAdministrator();

        $event = DB::transaction(function () use ($eventId): GuildEvent {
            $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            $this->ensureParticipantShareTokens($event);

            return $event;
        });
        $this->previewEventId = $eventId;
        $this->draftDescription = $event->description ?? '';
    }

    public function saveDraftDescription(int $eventId): void
    {
        $this->authorizeAdministrator();
        $this->validate([
            'draftDescription' => ['required', 'string', 'max:1400'],
        ]);

        $event = DB::transaction(function () use ($eventId): GuildEvent {
            $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->status !== 'draft') {
                throw ValidationException::withMessages([
                    'event' => 'La descripción solo se puede cambiar antes de confirmar el evento.',
                ]);
            }

            $event->update(['description' => $this->draftDescription]);

            return $event;
        });

        $this->draftDescription = $event->description;
        $this->dispatch('notify', [
            'message' => 'Descripción guardada.',
            'type' => 'success',
        ]);
    }

    public function send(int $eventId): void
    {
        $this->queueEvent($eventId, false);
    }

    public function cancelDraft(int $eventId): void
    {
        $this->authorizeAdministrator();

        $event = DB::transaction(function () use ($eventId): GuildEvent {
            $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->status !== 'draft') {
                throw ValidationException::withMessages([
                    'event' => 'Solo se pueden cancelar sorteos pendientes de confirmación.',
                ]);
            }

            $event->update(['status' => 'cancelled']);

            return $event;
        });

        if ($this->previewEventId === $event->id) {
            $this->previewEventId = null;
        }

        $this->dispatch('notify', [
            'message' => 'Sorteo cancelado. Puedes generar uno nuevo.',
            'type' => 'success',
        ]);
    }

    public function deleteEvent(int $eventId): void
    {
        $this->authorizeAdministrator();

        $deletion = DB::transaction(function () use ($eventId): ?array {
            $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->status === 'sending' || $event->admin_notification_status === 'sending') {
                return null;
            }

            $imagePaths = collect([$event->location_image_path])
                ->merge($event->participants()->pluck('location_image_path'))
                ->filter(fn ($path): bool => is_string($path) && $path !== '')
                ->unique()
                ->values();
            $eventName = $event->name;
            $event->delete();

            $unreferencedImagePaths = $imagePaths
                ->reject(fn (string $path): bool => GuildEvent::where('location_image_path', $path)->exists()
                    || GuildEventParticipant::where('location_image_path', $path)->exists())
                ->all();

            return [$eventName, $unreferencedImagePaths];
        });

        if ($deletion === null) {
            $this->dispatch('notify', [
                'message' => 'No se puede eliminar un evento mientras se están enviando mensajes.',
                'type' => 'error',
            ]);

            return;
        }

        [$eventName, $imagePaths] = $deletion;
        if ($this->previewEventId === $eventId) {
            $this->previewEventId = null;
        }

        if ($imagePaths !== [] && ! Storage::disk('local')->delete($imagePaths)) {
            Log::warning('Secret Santa event was deleted but some coffer images could not be removed.', [
                'event_id' => $eventId,
            ]);
            $this->dispatch('notify', [
                'message' => 'El evento se eliminó, pero algunas imágenes no pudieron borrarse. Contacta a un administrador del sistema.',
                'type' => 'error',
            ]);

            return;
        }

        $this->dispatch('notify', [
            'message' => "El evento «{$eventName}» y sus imágenes privadas fueron eliminados.",
            'type' => 'success',
        ]);
    }

    public function retryFailed(int $eventId): void
    {
        $this->queueEvent($eventId, true);
    }

    public function retryAdministratorNotification(int $eventId, NotificationService $discord): void
    {
        $this->authorizeAdministrator();

        $adminDiscordId = auth()->user()->authProviders()
            ->where('provider', 'discord')
            ->value('provider_id');

        if (! $adminDiscordId) {
            $this->dispatch('notify', [
                'message' => 'No se pudo reintentar el aviso: vincula una cuenta de Discord con este usuario administrador.',
                'type' => 'error',
            ]);

            return;
        }

        $event = DB::transaction(function () use ($eventId, $adminDiscordId): ?GuildEvent {
            $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->admin_notification_status !== 'failed') {
                return null;
            }

            $event->update([
                'admin_discord_user_id' => $adminDiscordId,
                'admin_notification_status' => 'sending',
            ]);

            return $event->loadCount([
                'participants as delivered_count' => fn ($query) => $query->where('delivery_status', 'sent'),
                'participants as failed_count' => fn ($query) => $query->where('delivery_status', 'failed'),
            ]);
        });

        if (! $event) {
            return;
        }

        $sent = $discord->sendDirectMessage(
            $adminDiscordId,
            $this->administratorSummary($event, $event->delivered_count, $event->failed_count),
            true
        );

        $event->update([
            'admin_notification_status' => $sent ? 'sent' : 'failed',
            'admin_notified_at' => $sent ? now() : null,
        ]);

        $this->dispatch('notify', [
            'message' => $sent
                ? 'Aviso enviado por Discord.'
                : 'Discord no pudo entregar el aviso. El estado sigue visible en este módulo.',
            'type' => $sent ? 'success' : 'error',
        ]);
    }

    private function queueEvent(int $eventId, bool $retryFailed): void
    {
        $this->authorizeAdministrator();

        $adminDiscordId = auth()->user()->authProviders()
            ->where('provider', 'discord')
            ->value('provider_id');

        $previousState = null;

        try {
            $previousState = DB::transaction(function () use ($eventId, $retryFailed, $adminDiscordId): array {
                $event = GuildEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
                $expectedStatus = $retryFailed ? 'completed_with_errors' : 'draft';

                if ($event->status !== $expectedStatus) {
                    throw ValidationException::withMessages([
                        'event' => 'El evento ya fue enviado o no está disponible para esta acción.',
                    ]);
                }
                if (! filled($event->description)) {
                    throw ValidationException::withMessages([
                        'event' => 'Agrega y guarda la descripción e instrucciones antes de confirmar el envío.',
                    ]);
                }

                $this->ensureParticipantShareTokens($event);

                if ($retryFailed) {
                    $failedCount = $event->participants()->where('delivery_status', 'failed')->count();
                    if ($failedCount === 0) {
                        throw ValidationException::withMessages([
                            'event' => 'No hay mensajes fallidos que reintentar.',
                        ]);
                    }

                    $event->participants()->where('delivery_status', 'failed')->update([
                        'delivery_status' => 'pending',
                        'delivered_at' => null,
                    ]);
                }

                $previous = [
                    'status' => $event->status,
                    'admin_notification_status' => $event->admin_notification_status,
                    'admin_discord_user_id' => $event->admin_discord_user_id,
                ];

                $event->update([
                    'status' => 'sending',
                    'admin_notification_status' => 'pending',
                    'admin_discord_user_id' => $adminDiscordId,
                    'completed_at' => null,
                ]);

                return $previous;
            });

            SendSecretSantaMessages::dispatch($eventId);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($previousState !== null) {
                DB::transaction(function () use ($eventId, $previousState, $retryFailed): void {
                    $event = GuildEvent::whereKey($eventId)->lockForUpdate()->first();
                    if (! $event || $event->status !== 'sending') {
                        return;
                    }

                    if ($retryFailed) {
                        $event->participants()->where('delivery_status', 'pending')->update([
                            'delivery_status' => 'failed',
                        ]);
                    }

                    $event->update([
                        'status' => $previousState['status'],
                        'admin_notification_status' => $previousState['admin_notification_status'],
                        'admin_discord_user_id' => $previousState['admin_discord_user_id'],
                    ]);
                });
            }

            Log::error('Unable to queue secret-santa message delivery.', [
                'event_id' => $eventId,
                'error' => $exception->getMessage(),
            ]);

            $this->dispatch('notify', [
                'message' => 'No se pudo iniciar el envío. El evento sigue guardado y puedes volver a intentarlo.',
                'type' => 'error',
            ]);

            return;
        }

        $this->previewEventId = $eventId;
        $this->dispatch('notify', [
            'message' => $retryFailed
                ? 'Se inició el reintento de los mensajes fallidos.'
                : ($adminDiscordId
                    ? 'Se inició el envío de los mensajes privados.'
                    : 'Se inició el envío a participantes. El resumen por DM requiere vincular Discord a tu cuenta administradora.'),
            'type' => 'success',
        ]);
    }

    private function administratorSummary(GuildEvent $event, int $sent, int $failed): string
    {
        return "🎄 Evento finalizado: **{$event->name}**\n"
            ."Mensajes entregados: {$sent}\n"
            ."Mensajes fallidos: {$failed}\n"
            .'El detalle de asignaciones está disponible en el módulo de eventos de la web.';
    }

    private function ensureParticipantShareTokens(GuildEvent $event): void
    {
        foreach ($event->participants()->whereNull('share_token_hash')->get() as $participant) {
            $token = Str::random(64);
            $participant->update([
                'share_token' => $token,
                'share_token_hash' => hash('sha256', $token),
            ]);
        }
    }

    private function loadDiscordMembers(DiscordGuildMemberService $discordMembers, bool $refresh = false): void
    {
        try {
            $members = collect($discordMembers->allMembers($refresh))
                ->where('is_bot', false)
                ->values();
            $characterGroups = Personaje::whereIn('discord_user_id', $members->pluck('user_id'))
                ->orderByDesc('miembro')
                ->orderBy('id')
                ->get(['id', 'Name', 'discord_user_id'])
                ->groupBy('discord_user_id');

            $this->availableMembers = $members
                ->map(function (array $member) use ($characterGroups): array {
                    $character = $characterGroups->get($member['user_id'])?->first();

                    return $member + [
                        'character_name' => $character?->Name ?? $member['nickname'],
                        'personaje_id' => $character?->id,
                    ];
                })
                ->all();
            $this->discordMembersError = $this->availableMembers === []
                ? 'Discord no devolvió miembros. Verifica que el bot esté en el servidor y tenga habilitado Server Members Intent.'
                : '';

            $this->updatedSelectedParticipants();
        } catch (\RuntimeException $exception) {
            Log::warning('Unable to load Discord members for Secret Santa.', [
                'error' => $exception->getMessage(),
            ]);
            $this->availableMembers = [];
            $this->discordMembersError = 'No se pudo cargar la lista de Discord. Verifica el bot, el servidor y el permiso Server Members Intent.';
        }
    }

    private function authorizeAdministrator(): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole('Administrador'), 403);
    }
}
