<div class="space-y-8">
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <button type="button" wire:click="$set('statusFilter', 'pending')"
            class="rounded-lg border border-warning/40 bg-base-300 p-4 text-left shadow-sm transition {{ $statusFilter === 'pending' ? 'ring-2 ring-primary' : '' }}">
            <p class="text-xs uppercase tracking-wider text-content-light/60">Solicitudes pendientes</p>
            <p class="mt-1 text-3xl font-bold text-warning">{{ $stats['pending'] }}</p>
            <p class="text-xs text-content-light/60">de {{ $stats['total'] }} solicitudes · requieren revisión</p>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'approved')"
            class="rounded-lg border border-primary/30 bg-base-300 p-4 text-left shadow-sm transition {{ $statusFilter === 'approved' ? 'ring-2 ring-primary' : '' }}">
            <p class="text-xs uppercase tracking-wider text-content-light/60">Aprobadas por entregar</p>
            <p class="mt-1 text-3xl font-bold text-info">{{ $stats['approved'] }}</p>
            <p class="text-xs text-content-light/60">En espera de entrega</p>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'delivered')"
            class="rounded-lg border border-success/30 bg-base-300 p-4 text-left shadow-sm transition {{ $statusFilter === 'delivered' ? 'ring-2 ring-primary' : '' }}">
            <p class="text-xs uppercase tracking-wider text-content-light/60">Entregadas</p>
            <p class="mt-1 text-3xl font-bold text-success">{{ $stats['delivered'] }}</p>
            <p class="text-xs text-content-light/60">Con entrega confirmada</p>
        </button>

        <button type="button" wire:click="$set('statusFilter', 'rejected')"
            class="rounded-lg border border-error/30 bg-base-300 p-4 text-left shadow-sm transition {{ $statusFilter === 'rejected' ? 'ring-2 ring-primary' : '' }}">
            <p class="text-xs uppercase tracking-wider text-content-light/60">Rechazadas</p>
            <p class="mt-1 text-3xl font-bold text-error">{{ $stats['rejected'] }}</p>
            <p class="text-xs text-content-light/60">Solicitudes descartadas</p>
        </button>

        <div class="rounded-lg border border-accent/30 bg-base-300 p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wider text-content-light/60">Muertes sin solicitud</p>
            <p class="mt-1 text-3xl font-bold text-primary">{{ $stats['pending_deaths'] }}</p>
            <p class="text-xs text-content-light/60">Elegibles para registrar</p>
        </div>
    </section>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-content-accent">Solicitudes de reequipo</h2>
                <p class="text-sm text-content-light/70">Revisa las pérdidas registradas y confirma las entregas.</p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <x-input type="search" wire:model.live.debounce.400ms="requestSearch"
                    placeholder="Buscar por miembro..." class="w-64" />
                <label class="flex items-center gap-2 text-sm text-content-light">
                    Estado
                    <select wire:model.live="statusFilter" class="rounded-md border-base-300 bg-base-200 text-content-light">
                        <option value="pending">Pendientes</option>
                        <option value="approved">Aprobadas</option>
                        <option value="rejected">Rechazadas</option>
                        <option value="delivered">Entregadas</option>
                        <option value="all">Todas</option>
                    </select>
                </label>
            </div>
        </div>

        @if (! $guildConfigured)
            <div class="rounded-lg border border-warning/40 bg-warning/10 p-4 text-sm text-content-light">
                Falta configurar <code>LINHIR_GREMIO_ID</code>. No se pueden identificar muertes elegibles.
            </div>
        @endif

        <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-300">
            <table class="w-full min-w-[900px]">
                <thead>
                    <tr class="border-b border-primary/30 bg-base-300 text-left text-xs uppercase text-content-light">
                        <th class="px-4 py-3">Miembro / muerte</th>
                        <th class="px-4 py-3">Equipo perdido</th>
                        <th class="px-4 py-3">Estado / historial</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $request)
                        <tr wire:key="reequipment-request-{{ $request->id }}" class="border-b border-base-200 align-top">
                            <td class="px-4 py-4 text-sm text-content-light">
                                <div class="font-semibold">{{ $request->personaje?->Name ?? $request->killEvent?->victim_name }}</div>
                                <div class="text-xs text-content-light/70">
                                    Muerte {{ $request->kill_event_id }} ·
                                    {{ $request->killEvent?->battle_id ? 'Batalla '.$request->killEvent->battle_id : 'Enfrentamiento' }}
                                </div>
                                <div class="text-xs text-content-light/70">
                                    {{ $request->killEvent?->timestamp?->format('d/m/Y H:i') ?? 'Fecha no disponible' }}
                                    @if ($request->killEvent?->kill_area)
                                        · {{ $request->killEvent->kill_area }}
                                    @endif
                                </div>
                                @if ($request->killEvent?->battle_id)
                                    <a class="mt-1 inline-block text-xs text-primary hover:underline"
                                        href="{{ route('battles.show', ['id' => $request->killEvent->battle_id]) }}">
                                        Ver batalla
                                    </a>
                                @else
                                    <div class="mt-1 text-xs text-content-light/60">Enfrentamiento sin batalla registrada</div>
                                @endif
                                <div class="mt-1 text-xs text-content-light/70">
                                    Solicitante Discord: {{ $request->requested_by_discord_user_id ?? 'Gestión web' }}
                                </div>
                            </td>
                            <td class="px-4 py-4 text-sm text-content-light">
                                <ul class="space-y-1">
                                    @forelse ($request->killEvent?->victimEquipment ?? [] as $equipment)
                                        <li>{{ $equipment->count }} × {{ $equipment->item?->display_name ?? $equipment->item_type }}</li>
                                    @empty
                                        <li class="text-content-light/60">Sin equipo registrado</li>
                                    @endforelse
                                </ul>
                                <x-market-valuation :valuation="$valuations[$request->kill_event_id] ?? null" />
                            </td>
                            <td class="px-4 py-4 text-sm text-content-light">
                                <span @class([
                                    'inline-flex rounded-full px-2 py-1 text-xs font-semibold',
                                    'bg-warning/20 text-warning' => $request->status === 'pending',
                                    'bg-info/20 text-info' => $request->status === 'approved',
                                    'bg-error/20 text-error' => $request->status === 'rejected',
                                    'bg-success/20 text-success' => $request->status === 'delivered',
                                ])>
                                    {{ match ($request->status) {
                                        'pending' => 'Pendiente',
                                        'approved' => 'Aprobada',
                                        'rejected' => 'Rechazada',
                                        'delivered' => 'Entregada',
                                        default => $request->status,
                                    } }}
                                </span>
                                <ol class="mt-2 space-y-1 text-xs text-content-light/70">
                                    @foreach ($request->events as $event)
                                        <li>
                                            {{ $event->created_at?->format('d/m/Y H:i') }}
                                            · {{ match ($event->action) {
                                                'requested' => 'Solicitada',
                                                'approved' => 'Aprobada',
                                                'rejected' => 'Rechazada',
                                                'delivered' => 'Entrega confirmada',
                                                default => $event->action,
                                            } }}
                                            @if ($event->notes)
                                                — {{ $event->notes }}
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            </td>
                            <td class="px-4 py-4 text-right">
                                @if ($request->status === 'pending')
                                    <textarea wire:model="notes.{{ $request->id }}" rows="2"
                                        class="mb-2 w-full rounded-md border-base-300 bg-base-200 text-sm text-content-light"
                                        placeholder="Motivo opcional / requerido para rechazar"></textarea>
                                    @error('notes.' . $request->id)
                                        <p class="mb-2 text-left text-xs text-error">{{ $message }}</p>
                                    @enderror
                                    <div class="flex justify-end gap-2">
                                        <button wire:click="reject({{ $request->id }})"
                                            class="rounded-md bg-error px-3 py-2 text-xs font-semibold text-white">
                                            Rechazar
                                        </button>
                                        <button wire:click="approve({{ $request->id }})"
                                            class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white">
                                            Aprobar
                                        </button>
                                    </div>
                                @elseif ($request->status === 'approved')
                                    <textarea wire:model="notes.{{ $request->id }}" rows="2"
                                        class="mb-2 w-full rounded-md border-base-300 bg-base-200 text-sm text-content-light"
                                        placeholder="Detalle de entrega (opcional)"></textarea>
                                    <button wire:click="deliver({{ $request->id }})"
                                        class="rounded-md bg-success px-3 py-2 text-xs font-semibold text-white">
                                        Confirmar entrega
                                    </button>
                                @else
                                    <span class="text-xs text-content-light/60">Sin acciones disponibles</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-sm text-content-light/70">
                                No hay solicitudes que coincidan con los filtros aplicados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $requests->links('vendor.pagination.tailwind', ['pageName' => 'requestsPage']) }}</div>
    </section>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-xl font-bold text-content-accent">Muertes vinculadas sin solicitud</h2>
                <p class="text-sm text-content-light/70">Permite registrar una solicitud en nombre del miembro desde la web.</p>
            </div>
            <x-input type="search" wire:model.live.debounce.400ms="deathSearch"
                placeholder="Buscar miembro por nombre..." class="w-64" />
        </div>
        <div class="overflow-x-auto rounded-lg border border-base-300 bg-base-300">
            <table class="w-full min-w-[760px]">
                <thead>
                    <tr class="border-b border-primary/30 text-left text-xs uppercase text-content-light">
                        <th class="px-4 py-3">Miembro / muerte</th>
                        <th class="px-4 py-3">Equipo perdido</th>
                        <th class="px-4 py-3 text-right">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($eligibleDeaths as $event)
                        <tr wire:key="eligible-death-{{ $event->id }}" class="border-b border-base-200">
                            <td class="px-4 py-3 text-sm text-content-light">
                                <div class="font-semibold">{{ $event->victimCharacter?->Name ?? $event->victim_name }}</div>
                                <div class="text-xs text-content-light/70">
                                    {{ $event->timestamp?->format('d/m/Y H:i') }} ·
                                    {{ $event->battle_id ? 'Batalla '.$event->battle_id : 'Enfrentamiento' }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-sm text-content-light">
                                {{ $event->victimEquipment->map(fn ($item) => ($item->count.' × '.($item->item?->display_name ?? $item->item_type)))->join(', ') }}
                                <x-market-valuation :valuation="$valuations[$event->id] ?? null" />
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button wire:click="createForVictim({{ $event->id }})"
                                    wire:loading.attr="disabled"
                                    class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                    Registrar solicitud
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-6 text-center text-sm text-content-light/70">
                                No hay muertes recientes de miembros vinculados pendientes de solicitud.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $eligibleDeaths->links('vendor.pagination.tailwind', ['pageName' => 'deathsPage']) }}</div>
    </section>
</div>
