<div class="space-y-8">
    @if (! $guildConfigured)
        <div class="rounded-lg border border-warning/40 bg-warning/10 p-4 text-sm text-content-light">
            Falta configurar <code>LINHIR_GREMIO_ID</code>. No se podrán asignar personajes ni consultar cofres por miembro.
        </div>
    @endif

    @if ($pendingReviews->isNotEmpty())
        <section class="space-y-4 rounded-lg border border-warning/40 bg-warning/10 p-5">
            <div>
                <h2 class="text-xl font-bold text-content-accent">Revisiones pendientes por salida</h2>
                <p class="text-sm text-content-light/70">
                    Decide si se conserva o libera cada asignación. La propiedad y el cofre físico no se eliminan.
                </p>
            </div>

            <div class="space-y-3">
                @foreach ($pendingReviews as $review)
                    @php
                        $assignment = $review->assignment;
                        $chest = $assignment?->chest;
                        $building = $chest?->building;
                        $property = $building?->property;
                    @endphp
                    <article wire:key="departure-review-{{ $review->id }}"
                        class="rounded-md border border-base-300 bg-base-200 p-4">
                        <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                            <div class="text-sm text-content-light">
                                <div class="font-semibold">{{ $assignment?->character?->Name ?? 'Personaje no disponible' }}</div>
                                <div class="text-content-light/70">
                                    {{ $property?->name ?? 'Propiedad' }}
                                    · {{ $building?->nombre ?: 'Edificio '.$building?->numero_edificio }}
                                    · {{ $chest?->label ?? 'Cofre' }}
                                </div>
                                <div class="mt-1 text-xs text-content-light/60">
                                    Solicitud: {{ $review->created_at?->format('d/m/Y H:i') }}
                                </div>
                            </div>

                            <div class="w-full space-y-2 md:max-w-md">
                                <textarea wire:model="releaseReasons.review-{{ $review->id }}" rows="2"
                                    class="w-full rounded-md border-base-300 bg-base-100 text-sm text-content-light"
                                    placeholder="Nota opcional para la decisión"></textarea>
                                <div class="flex justify-end gap-2">
                                    <button wire:click="resolveDepartureReview({{ $review->id }}, 'keep')"
                                        wire:loading.attr="disabled"
                                        class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                        Mantener asignación
                                    </button>
                                    <button wire:click="resolveDepartureReview({{ $review->id }}, 'release')"
                                        wire:confirm="¿Liberar la asignación de este personaje? El historial se conservará."
                                        wire:loading.attr="disabled"
                                        class="rounded-md bg-error px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                        Liberar asignación
                                    </button>
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="space-y-4 rounded-lg border border-base-300 bg-base-200 p-5">
        <div>
            <h2 class="text-xl font-bold text-content-accent">
                {{ $editingPropertyId ? 'Editar propiedad' : 'Registrar propiedad' }}
            </h2>
            <p class="text-sm text-content-light/70">
                Registra islas gremiales, islas personales y HO. La imagen debe identificar la propiedad y sus casas.
            </p>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="text-sm text-content-light">
                Nombre
                <input wire:model="propertyName" type="text" maxlength="255"
                    class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                @error('propertyName') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="text-sm text-content-light">
                Tipo
                <select wire:model.live="propertyType"
                    class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                    <option value="Isla Gremial">Isla gremial</option>
                    <option value="Isla Personal">Isla personal</option>
                    <option value="HO">Hideout (HO)</option>
                    @if ($propertyType === 'HQ')
                        <option value="HQ">HQ existente</option>
                    @endif
                </select>
                @error('propertyType') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            @if ($propertyType === 'Isla Personal')
                <label class="text-sm text-content-light">
                    Personaje propietario
                    <select wire:model="propertyOwnerId"
                        class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                        <option value="">Selecciona un personaje</option>
                        @foreach ($characters as $character)
                            <option value="{{ $character->id }}">{{ $character->Name }}</option>
                        @endforeach
                    </select>
                    @error('propertyOwnerId') <span class="text-xs text-error">{{ $message }}</span> @enderror
                </label>
            @endif

            <label class="text-sm text-content-light md:col-span-2">
                Descripción
                <textarea wire:model="propertyDescription" rows="2"
                    class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light"></textarea>
                @error('propertyDescription') <span class="text-xs text-error">{{ $message }}</span> @enderror
            </label>

            <label class="text-sm text-content-light md:col-span-2">
                Imagen del mapa de la propiedad
                <input wire:model="propertyMap" type="file" accept=".jpg,.jpeg,.png,.webp"
                    class="mt-1 block w-full text-sm text-content-light">
                <span class="text-xs text-content-light/60">JPG, PNG o WebP; máximo 5 MB.
                    {{ $editingPropertyId ? 'Deja vacío para conservar la imagen actual.' : '' }}</span>
                @error('propertyMap') <span class="block text-xs text-error">{{ $message }}</span> @enderror
            </label>
        </div>

        <div class="flex flex-wrap gap-2">
            <button wire:click="saveProperty" wire:loading.attr="disabled"
                class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
                {{ $editingPropertyId ? 'Guardar cambios' : 'Registrar propiedad' }}
            </button>
            @if ($editingPropertyId)
                <button wire:click="cancelPropertyEdit"
                    class="rounded-md border border-base-300 px-4 py-2 text-sm text-content-light">
                    Cancelar edición
                </button>
            @endif
        </div>
    </section>

    <section class="space-y-4">
        <div>
            <h2 class="text-xl font-bold text-content-accent">Propiedades registradas</h2>
            <p class="text-sm text-content-light/70">
                Las propiedades desactivadas se conservan, pero no aparecen en las consultas de la API.
            </p>
        </div>

        @forelse ($properties as $property)
            <article wire:key="property-{{ $property->id }}"
                class="space-y-4 rounded-lg border border-base-300 bg-base-200 p-5">
                <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                    <div class="flex gap-4">
                        @if ($property->map_image_path)
                            <a href="{{ route('cofres.property-image', $property) }}" target="_blank" rel="noopener">
                                <img src="{{ route('cofres.property-image', $property) }}" alt="Mapa de {{ $property->name }}"
                                    class="h-24 w-32 rounded-md border border-base-300 object-cover">
                            </a>
                        @endif
                        <div class="text-sm text-content-light">
                            <h3 class="font-semibold">{{ $property->name }}</h3>
                            <p class="text-content-light/70">{{ $property->type }}</p>
                            @if ($property->ownerCharacter)
                                <p class="text-content-light/70">Propietario: {{ $property->ownerCharacter->Name }}</p>
                            @endif
                            @if ($property->description)
                                <p class="mt-1 max-w-2xl text-content-light/70">{{ $property->description }}</p>
                            @endif
                            <span @class([
                                'mt-2 inline-flex rounded-full px-2 py-1 text-xs font-semibold',
                                'bg-success/20 text-success' => $property->is_active,
                                'bg-base-300 text-content-light/60' => ! $property->is_active,
                            ])>{{ $property->is_active ? 'Activa' : 'Inactiva' }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button wire:click="editProperty({{ $property->id }})"
                            class="rounded-md border border-base-300 px-3 py-2 text-xs text-content-light">
                            Editar
                        </button>
                        <button wire:click="toggleProperty({{ $property->id }})"
                            wire:confirm="¿{{ $property->is_active ? 'Desactivar' : 'Activar' }} esta propiedad? No se borrarán sus edificios ni asignaciones."
                            class="rounded-md border border-base-300 px-3 py-2 text-xs text-content-light">
                            {{ $property->is_active ? 'Desactivar' : 'Activar' }}
                        </button>
                    </div>
                </div>

                @if ((string) $selectedPropertyId === (string) $property->id)
                    <div class="space-y-5 border-t border-base-300 pt-5">
                        @if ($property->is_active)
                            <div class="space-y-3">
                                <div>
                                    <h4 class="font-semibold text-content-light">
                                        {{ $editingBuildingId ? 'Editar edificio' : 'Agregar edificio / casa' }}
                                    </h4>
                                    <p class="text-xs text-content-light/60">
                                        Incluye una imagen que señale visualmente los cofres dentro de esta casa.
                                    </p>
                                </div>
                                <div class="grid gap-3 md:grid-cols-3">
                                    <label class="text-xs text-content-light">
                                        Número interno del edificio
                                        <input wire:model="buildingNumber" type="number" min="1" max="999"
                                            class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                                        @error('buildingNumber') <span class="text-error">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="text-xs text-content-light">
                                        Nombre (opcional)
                                        <input wire:model="buildingName" type="text"
                                            class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                                        @error('buildingName') <span class="text-error">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="text-xs text-content-light">
                                        Tipo
                                        <select wire:model="buildingType"
                                            class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                                            <option value="CASA">Casa</option>
                                            <option value="Crafteo">Crafteo</option>
                                            <option value="Refinamiento">Refinamiento</option>
                                            <option value="OTRO">Otro</option>
                                        </select>
                                    </label>
                                    <label class="text-xs text-content-light">
                                        Capacidad de cofres
                                        <input wire:model="buildingCapacity" type="number" min="1" max="200"
                                            class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                                        @error('buildingCapacity') <span class="text-error">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="text-xs text-content-light md:col-span-2">
                                        Descripción de ubicación
                                        <input wire:model="buildingDescription" type="text"
                                            class="mt-1 w-full rounded-md border-base-300 bg-base-100 text-content-light">
                                        @error('buildingDescription') <span class="text-error">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="text-xs text-content-light md:col-span-3">
                                        Mapa de cofres del edificio
                                        <input wire:model="buildingMap" type="file" accept=".jpg,.jpeg,.png,.webp"
                                            class="mt-1 block w-full text-sm text-content-light">
                                        @error('buildingMap') <span class="text-error">{{ $message }}</span> @enderror
                                    </label>
                                </div>
                                <div class="flex gap-2">
                                    <button wire:click="createBuilding" wire:loading.attr="disabled"
                                        class="rounded-md bg-primary px-4 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                        {{ $editingBuildingId ? 'Guardar edificio' : 'Agregar edificio' }}
                                    </button>
                                    @if ($editingBuildingId)
                                        <button wire:click="cancelBuildingEdit"
                                            class="rounded-md border border-base-300 px-3 py-2 text-xs text-content-light">
                                            Cancelar
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-warning">Activa la propiedad para administrar edificios y cofres.</p>
                        @endif

                        <div class="grid gap-4 lg:grid-cols-2">
                            @forelse ($property->buildings as $building)
                                <div wire:key="building-{{ $building->id }}"
                                    class="space-y-3 rounded-md border border-base-300 bg-base-100 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex gap-3">
                                            @if ($building->chest_map_image_path)
                                                <a href="{{ route('cofres.building-image', $building) }}" target="_blank" rel="noopener">
                                                    <img src="{{ route('cofres.building-image', $building) }}"
                                                        alt="Mapa de cofres del edificio {{ $building->numero_edificio }}"
                                                        class="h-16 w-24 rounded border border-base-300 object-cover">
                                                </a>
                                            @endif
                                            <div class="text-sm text-content-light">
                                                <div class="font-semibold">
                                                    {{ $building->nombre ?: 'Edificio '.$building->numero_edificio }}
                                                </div>
                                                <div class="text-xs text-content-light/70">
                                                    {{ $building->tipo }} · {{ $building->chests->where('is_active', true)->count() }}/{{ $building->capacidad_max_cofres }} cofres
                                                </div>
                                                @if ($building->descripcion_posicion)
                                                    <div class="text-xs text-content-light/70">{{ $building->descripcion_posicion }}</div>
                                                @endif
                                                @unless ($building->activo)
                                                    <span class="text-xs text-warning">Edificio inactivo</span>
                                                @endunless
                                            </div>
                                        </div>
                                        <div class="flex flex-col gap-1">
                                            <button wire:click="editBuilding({{ $building->id }})"
                                                class="rounded border border-base-300 px-2 py-1 text-xs text-content-light">
                                                Editar
                                            </button>
                                            <button wire:click="toggleBuilding({{ $building->id }})"
                                                wire:confirm="¿{{ $building->activo ? 'Desactivar' : 'Activar' }} este edificio? Se conservarán sus cofres."
                                                class="rounded border border-base-300 px-2 py-1 text-xs text-content-light">
                                                {{ $building->activo ? 'Desactivar' : 'Activar' }}
                                            </button>
                                            @if ($building->activo && $property->is_active)
                                                <button wire:click="selectBuilding({{ $building->id }})"
                                                    class="rounded border border-primary px-2 py-1 text-xs text-primary">
                                                    {{ (string) $selectedBuildingId === (string) $building->id ? 'Seleccionado' : 'Gestionar cofres' }}
                                                </button>
                                            @endif
                                        </div>
                                    </div>

                                    @if ((string) $selectedBuildingId === (string) $building->id)
                                        <div class="space-y-3 border-t border-base-300 pt-3">
                                            <h5 class="text-sm font-semibold text-content-light">
                                                {{ $editingChestId ? 'Editar cofre' : 'Agregar cofre' }}
                                            </h5>
                                            <div class="grid gap-2 sm:grid-cols-2">
                                                <label class="text-xs text-content-light">
                                                    Etiqueta del cofre
                                                    <input wire:model="chestLabel" type="text" maxlength="50"
                                                        placeholder="Ej. Cofre junto a la entrada"
                                                        class="mt-1 w-full rounded-md border-base-300 bg-base-200 text-content-light">
                                                    @error('chestLabel') <span class="text-error">{{ $message }}</span> @enderror
                                                </label>
                                                <label class="text-xs text-content-light">
                                                    Ubicación visual (opcional)
                                                    <input wire:model="chestLocation" type="text"
                                                        class="mt-1 w-full rounded-md border-base-300 bg-base-200 text-content-light">
                                                    @error('chestLocation') <span class="text-error">{{ $message }}</span> @enderror
                                                </label>
                                            </div>
                                            <div class="flex gap-2">
                                                <button wire:click="createChest" wire:loading.attr="disabled"
                                                    class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                                    {{ $editingChestId ? 'Guardar cofre' : 'Agregar cofre' }}
                                                </button>
                                                @if ($editingChestId)
                                                    <button wire:click="cancelChestEdit"
                                                        class="rounded-md border border-base-300 px-3 py-2 text-xs text-content-light">
                                                        Cancelar
                                                    </button>
                                                @endif
                                            </div>

                                            <div class="space-y-3">
                                                @forelse ($building->chests as $chest)
                                                    <div wire:key="chest-{{ $chest->id }}"
                                                        class="rounded-md border border-base-300 p-3">
                                                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                                            <div class="text-sm text-content-light">
                                                                <div class="font-semibold">{{ $chest->label }}</div>
                                                                @if ($chest->location_description)
                                                                    <div class="text-xs text-content-light/70">{{ $chest->location_description }}</div>
                                                                @endif
                                                                @unless ($chest->is_active)
                                                                    <span class="text-xs text-warning">Inactivo</span>
                                                                @endunless
                                                                <ul class="mt-2 space-y-1">
                                                                    @forelse ($chest->activeAssignments as $assignment)
                                                                        <li class="text-xs">
                                                                            {{ $assignment->character?->Name ?? 'Personaje no disponible' }}
                                                                            <span class="text-content-light/60">
                                                                                · asignado {{ $assignment->assigned_at?->format('d/m/Y') }}
                                                                            </span>
                                                                            <div class="ml-3 text-content-light/60">
                                                                                @foreach ($assignment->events->take(-4) as $event)
                                                                                    <div>
                                                                                        {{ $event->created_at?->format('d/m/Y H:i') }}
                                                                                        · {{ $event->action }}
                                                                                        @if ($event->notes) — {{ $event->notes }} @endif
                                                                                    </div>
                                                                                @endforeach
                                                                            </div>
                                                                        </li>
                                                                    @empty
                                                                        <li class="text-xs text-content-light/60">Sin personajes asignados</li>
                                                                    @endforelse
                                                                </ul>
                                                            </div>
                                                            <div class="flex flex-wrap gap-2">
                                                                <button wire:click="editChest({{ $chest->id }})"
                                                                    class="rounded border border-base-300 px-2 py-1 text-xs text-content-light">
                                                                    Editar
                                                                </button>
                                                                <button wire:click="toggleChest({{ $chest->id }})"
                                                                    wire:confirm="¿{{ $chest->is_active ? 'Desactivar' : 'Activar' }} este cofre? Se conservarán sus asignaciones e historial."
                                                                    class="rounded border border-base-300 px-2 py-1 text-xs text-content-light">
                                                                    {{ $chest->is_active ? 'Desactivar' : 'Activar' }}
                                                                </button>
                                                            </div>
                                                        </div>

                                                        @if ($chest->is_active)
                                                            <div class="mt-3 border-t border-base-300 pt-3">
                                                                @if ($chest->activeAssignments->count() < 2)
                                                                    <div class="flex flex-col gap-2 sm:flex-row">
                                                                        <select wire:model="assignmentCharacterIds.{{ $chest->id }}"
                                                                            class="min-w-0 flex-1 rounded-md border-base-300 bg-base-200 text-xs text-content-light">
                                                                            <option value="">Selecciona un personaje de Linhir</option>
                                                                            @foreach ($characters as $character)
                                                                                <option value="{{ $character->id }}">
                                                                                    {{ $character->Name }} ({{ $character->Id_albion }})
                                                                                </option>
                                                                            @endforeach
                                                                        </select>
                                                                        <button wire:click="assignCharacter({{ $chest->id }})"
                                                                            wire:loading.attr="disabled"
                                                                            class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                                                                            Asignar personaje
                                                                        </button>
                                                                    </div>
                                                                    @error('assignmentCharacterIds.'.$chest->id)
                                                                        <p class="mt-1 text-xs text-error">{{ $message }}</p>
                                                                    @enderror
                                                                @endif

                                                                @foreach ($chest->activeAssignments as $assignment)
                                                                    <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto]">
                                                                        <div>
                                                                            <textarea wire:model="releaseReasons.{{ $assignment->id }}" rows="1"
                                                                                class="w-full rounded-md border-base-300 bg-base-200 text-xs text-content-light"
                                                                                placeholder="Motivo para liberar (requerido)"></textarea>
                                                                            @error('releaseReasons.'.$assignment->id)
                                                                                <p class="text-xs text-error">{{ $message }}</p>
                                                                            @enderror
                                                                        </div>
                                                                        <button wire:click="releaseAssignment({{ $assignment->id }})"
                                                                            wire:confirm="¿Liberar esta asignación? El historial se conservará."
                                                                            class="rounded-md border border-error px-3 py-2 text-xs text-error">
                                                                            Liberar asignación
                                                                        </button>
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    </div>
                                                @empty
                                                    <p class="text-xs text-content-light/60">Todavía no hay cofres en este edificio.</p>
                                                @endforelse
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-content-light/60">Todavía no hay edificios registrados.</p>
                            @endforelse
                        </div>
                    </div>
                @endif
            </article>
        @empty
            <div class="rounded-lg border border-base-300 bg-base-200 p-6 text-center text-sm text-content-light/70">
                Todavía no hay propiedades registradas.
            </div>
        @endforelse
    </section>
</div>
