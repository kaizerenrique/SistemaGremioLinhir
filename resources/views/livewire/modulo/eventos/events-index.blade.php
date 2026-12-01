<div>
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg bg-base-300 p-5 shadow">
            <h3 class="text-lg font-semibold text-content-light">Amigo secreto</h3>
            <p class="mt-1 text-sm text-content-light/70">
                Busca y selecciona miembros del servidor de Discord, incluidos los que todavía no están registrados en la web.
                Revisa el nombre del personaje y carga la imagen del cofre de cada participante.
            </p>
            @unless($adminDiscordLinked)
                <p class="mt-3 rounded border border-warning/40 bg-warning/10 p-3 text-sm text-content-light">
                    Los DMs a participantes pueden enviarse sin vincular Discord a esta cuenta. Para recibir el resumen del evento por DM, vincula tu cuenta de Discord.
                </p>
            @endunless
            <p class="mt-2 text-xs text-content-light/60">
                El envío se procesa en segundo plano; el servidor debe tener un worker de Laravel activo.
            </p>

            <div class="mt-5">
                <x-label for="eventName" value="Nombre del evento" />
                <x-input id="eventName" type="text" wire:model="eventName" class="mt-1 block w-full" />
                @error('eventName')
                    <span class="text-sm text-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="mt-5">
                <x-label for="description" value="Descripción e instrucciones para los participantes" />
                <textarea
                    id="description"
                    wire:model="description"
                    rows="5"
                    maxlength="1400"
                    class="mt-1 block w-full rounded-md border-base-200 bg-base-100 text-content-light shadow-sm focus:border-primary focus:ring-primary"
                    placeholder="Explica el contexto del evento, las reglas y cualquier instrucción importante."
                ></textarea>
                <p class="mt-1 text-xs text-content-light/60">Este texto se incluirá en cada DM y en su enlace privado. Máximo 1.400 caracteres.</p>
                @error('description')
                    <span class="text-sm text-error">{{ $message }}</span>
                @enderror
            </div>

            <div class="mt-5 flex flex-wrap items-end gap-3">
                <div class="min-w-[220px] flex-1">
                    <x-label for="memberSearch" value="Buscar personaje o usuario de Discord" />
                    <x-input
                        id="memberSearch"
                        type="search"
                        wire:model.live.debounce.300ms="memberSearch"
                        placeholder="Escribe un nombre..."
                        class="mt-1 block w-full"
                    />
                </div>
                <x-secondary-button wire:click="refreshMembers" wire:loading.attr="disabled">
                    Actualizar miembros
                </x-secondary-button>
            </div>

            @if($discordMembersError)
                <div class="mt-3 rounded border border-error/30 bg-error/10 p-3 text-sm text-error">
                    {{ $discordMembersError }}
                </div>
            @endif

            <div class="mt-4 flex items-center justify-between">
                <h4 class="font-medium text-content-light">Miembros humanos de Discord</h4>
                <span class="text-xs text-content-light/60">{{ count($selectedParticipants) }} seleccionados · {{ $members->count() }} resultados</span>
            </div>
            @error('selectedParticipants')
                <div class="mt-2 rounded border border-error/30 bg-error/10 p-3 text-sm text-error">{{ $message }}</div>
            @enderror

            <div class="mt-3 max-h-80 space-y-1 overflow-y-auto rounded border border-base-200 p-2">
                @forelse($members as $member)
                    <label class="flex cursor-pointer items-center gap-3 rounded px-2 py-2 text-sm hover:bg-base-200/60">
                        <input
                            type="checkbox"
                            value="{{ $member['user_id'] }}"
                            wire:model="selectedParticipants"
                            class="rounded border-base-100 bg-base-100 text-primary focus:ring-primary"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-content-light">{{ $member['character_name'] }}</span>
                            <span class="block truncate text-xs text-content-light/60">{{ $member['nickname'] }} · &#64;{{ $member['username'] }}</span>
                        </span>
                        @if(!$member['personaje_id'])
                            <span class="text-xs text-warning">Nombre editable</span>
                        @endif
                    </label>
                @empty
                    <p class="p-3 text-sm text-content-light/70">No se encontraron miembros con esa búsqueda.</p>
                @endforelse
            </div>

            @if($selectedMembers->isNotEmpty())
                <div class="mt-5">
                    <h4 class="font-medium text-content-light">Datos individuales de los seleccionados</h4>
                    <p class="mt-1 text-xs text-content-light/60">
                        Cada persona recibirá la imagen de su propio cofre junto al nombre de su amigo secreto.
                    </p>
                    <div class="mt-3 max-h-[34rem] space-y-3 overflow-y-auto">
                        @foreach($selectedMembers as $member)
                            @php($discordUserId = $member['user_id'])
                            <div wire:key="selected-discord-member-{{ $discordUserId }}" class="rounded border border-base-200 p-3">
                                <label for="participant-name-{{ $discordUserId }}" class="text-sm font-medium text-content-light">
                                    {{ $member['nickname'] }}
                                </label>
                                <x-input
                                    id="participant-name-{{ $discordUserId }}"
                                    type="text"
                                    wire:model="participantNames.{{ $discordUserId }}"
                                    placeholder="Nombre del personaje en Albion"
                                    class="mt-1 block w-full"
                                />
                                @error("participantNames.{$discordUserId}")
                                    <span class="text-sm text-error">{{ $message }}</span>
                                @enderror

                                <label for="participant-image-{{ $discordUserId }}" class="mt-3 block text-sm text-content-light">
                                    Imagen de localización del cofre
                                </label>
                                <input
                                    id="participant-image-{{ $discordUserId }}"
                                    type="file"
                                    wire:model="participantImages.{{ $discordUserId }}"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="mt-1 block w-full text-sm text-content-light"
                                />
                                <p class="mt-1 text-xs text-content-light/60">JPG, PNG o WebP; máximo 5 MB.</p>
                                @error("participantImages.{$discordUserId}")
                                    <span class="text-sm text-error">{{ $message }}</span>
                                @enderror
                                @if(isset($participantImages[$discordUserId]))
                                    <img
                                        src="{{ $participantImages[$discordUserId]->temporaryUrl() }}"
                                        alt="Vista previa del cofre de {{ $member['character_name'] }}"
                                        class="mt-2 max-h-36 rounded border border-base-200 object-contain"
                                    />
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="mt-4 flex justify-end">
                <x-button wire:click="generate" wire:loading.attr="disabled">
                    Generar sorteo para revisión
                </x-button>
            </div>
        </section>

        <section class="rounded-lg bg-base-300 p-5 shadow">
            <h3 class="text-lg font-semibold text-content-light">Eventos recientes</h3>
            <p class="mt-1 text-sm text-content-light/70">El detalle de las asignaciones solo es visible para administradores.</p>

            <div class="mt-4 space-y-2">
                @forelse($events as $event)
                    <div class="flex items-center justify-between gap-3 rounded border border-base-200 bg-base-200/40 p-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-content-light">{{ $event->name }}</p>
                            <p class="text-xs text-content-light/60">
                                {{ $event->participants_count }} participantes ·
                                @switch($event->status)
                                    @case('draft') Pendiente de confirmación @break
                                    @case('sending') Enviando mensajes @break
                                    @case('completed') Completado @break
                                    @case('completed_with_errors') Completado con fallos @break
                                    @case('cancelled') Cancelado @break
                                    @default {{ $event->status }}
                                @endswitch
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <x-secondary-button wire:click="review({{ $event->id }})">
                                Revisar
                            </x-secondary-button>
                            <x-danger-button
                                wire:click="deleteEvent({{ $event->id }})"
                                wire:confirm="¿Eliminar permanentemente este evento, sus asignaciones y las imágenes privadas de los cofres?"
                                wire:loading.attr="disabled"
                                :disabled="$event->status === 'sending' || $event->admin_notification_status === 'sending'"
                                title="{{ $event->status === 'sending' || $event->admin_notification_status === 'sending' ? 'No se puede eliminar mientras se envían mensajes.' : 'Eliminar evento' }}"
                                class="disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                Eliminar
                            </x-danger-button>
                        </div>
                    </div>
                @empty
                    <p class="rounded border border-base-200 p-4 text-sm text-content-light/70">
                        Aún no se han generado eventos.
                    </p>
                @endforelse
            </div>
            <div class="mt-4">
                {{ $events->links() }}
            </div>
        </section>
    </div>

    @if($previewEvent)
        <section
            class="mt-6 rounded-lg border border-primary/30 bg-base-300 p-5 shadow"
            @if($previewEvent->status === 'sending') wire:poll.5s @endif
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 class="text-lg font-semibold text-content-light">{{ $previewEvent->name }}</h3>
                    <p class="text-sm text-content-light/70">
                        @if($previewEvent->status === 'draft')
                            Revisa las asignaciones. No se enviará ningún mensaje hasta confirmar.
                        @elseif($previewEvent->status === 'sending')
                            Los mensajes se están procesando en segundo plano.
                        @else
                            Estado: {{ $previewEvent->status === 'completed' ? 'completado' : 'completado con fallos' }}.
                        @endif
                    </p>
                    @if($previewEvent->description)
                        <p class="mt-2 max-w-3xl whitespace-pre-line text-sm text-content-light/80">{{ $previewEvent->description }}</p>
                    @endif
                </div>

                @if($previewEvent->status === 'draft')
                    <div class="flex gap-2">
                        <x-secondary-button wire:click="cancelDraft({{ $previewEvent->id }})" wire:loading.attr="disabled">
                            Cancelar sorteo
                        </x-secondary-button>
                        <x-button wire:click="send({{ $previewEvent->id }})" wire:loading.attr="disabled">
                            Confirmar y enviar por Discord
                        </x-button>
                    </div>
                @elseif($previewEvent->status === 'completed_with_errors' && $previewEvent->participants->contains('delivery_status', 'failed'))
                    <x-button wire:click="retryFailed({{ $previewEvent->id }})" wire:loading.attr="disabled">
                        Reintentar mensajes fallidos
                    </x-button>
                @endif
            </div>

            @if($previewEvent->admin_notification_status === 'failed')
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded border border-warning/40 bg-warning/10 p-3 text-sm">
                    <span class="text-content-light">No se pudo entregar el resumen al administrador por Discord.</span>
                    <x-secondary-button wire:click="retryAdministratorNotification({{ $previewEvent->id }})">
                        Reintentar aviso al administrador
                    </x-secondary-button>
                </div>
            @elseif($previewEvent->status !== 'draft')
                <p class="mt-3 text-xs text-content-light/70">
                    Aviso al administrador por Discord:
                    {{ $previewEvent->admin_notification_status === 'sent' ? 'enviado' : 'pendiente' }}
                </p>
            @endif

            @error('event')
                <p class="mt-3 text-sm text-error">{{ $message }}</p>
            @enderror

            @if($previewEvent->status === 'draft')
                <div class="mt-4">
                    <label for="draftDescription" class="block text-sm font-medium text-content-light">
                        Descripción e instrucciones
                    </label>
                    <textarea
                        id="draftDescription"
                        wire:model="draftDescription"
                        rows="4"
                        maxlength="1400"
                        class="mt-1 block w-full rounded-md border-base-200 bg-base-100 text-content-light shadow-sm focus:border-primary focus:ring-primary"
                    ></textarea>
                    <x-secondary-button wire:click="saveDraftDescription({{ $previewEvent->id }})" class="mt-2">
                        Guardar descripción
                    </x-secondary-button>
                </div>
            @endif

            @if(in_array($previewEvent->status, ['completed', 'completed_with_errors'], true))
                <p class="mt-4 text-xs text-content-light/70">
                    Haz clic en cada campo de enlace privado para seleccionarlo y copiarlo. Cada enlace revela únicamente ese resultado.
                </p>
            @endif

            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-primary/30 text-xs uppercase text-content-light/70">
                        <tr>
                            <th class="px-3 py-2">Participante</th>
                            <th class="px-3 py-2">Amigo secreto</th>
                            <th class="px-3 py-2">Cofre del participante</th>
                            @if($previewEvent->status !== 'draft')
                                <th class="px-3 py-2">Entrega</th>
                            @endif
                            @if(in_array($previewEvent->status, ['completed', 'completed_with_errors'], true))
                                <th class="px-3 py-2">Enlace privado alternativo</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-base-200 text-content-light">
                        @foreach($previewEvent->participants->sortBy('participant_name') as $participant)
                            <tr>
                                <td class="px-3 py-2">{{ $participant->participant_name }}</td>
                                <td class="px-3 py-2">{{ $participant->recipient_name }}</td>
                                <td class="px-3 py-2">
                                    <img
                                        src="{{ route('events.participant-chest-image', ['event' => $previewEvent->id, 'participant' => $participant->id]) }}"
                                        alt="Localización del cofre de {{ $participant->participant_name }}"
                                        loading="lazy"
                                        class="max-h-20 max-w-32 rounded border border-base-200 object-contain"
                                    />
                                </td>
                                @if($previewEvent->status !== 'draft')
                                    <td class="px-3 py-2">
                                        @switch($participant->delivery_status)
                                            @case('sent') <span class="text-success">Enviado</span> @break
                                            @case('failed') <span class="text-error">Falló</span> @break
                                            @default <span class="text-content-light/60">Pendiente</span>
                                        @endswitch
                                    </td>
                                @endif
                                @if(in_array($previewEvent->status, ['completed', 'completed_with_errors'], true))
                                    <td class="px-3 py-2">
                                        <input
                                            type="text"
                                            readonly
                                            value="{{ $participant->share_url }}"
                                            onclick="this.select()"
                                            aria-label="Enlace privado para {{ $participant->participant_name }}"
                                            class="w-72 max-w-full rounded border border-base-200 bg-base-100 px-2 py-1 text-xs"
                                        />
                                        <a
                                            href="{{ $participant->share_url }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-1 inline-block text-xs text-primary underline"
                                        >Abrir enlace</a>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
