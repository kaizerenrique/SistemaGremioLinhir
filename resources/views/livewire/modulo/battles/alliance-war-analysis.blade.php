<div class="container mx-auto px-4 py-8">
    {{-- FORMULARIO DE BÚSQUEDA --}}
    <div class="bg-base-300 rounded-lg border border-base-300 p-6 mb-8 shadow-sm">
        <h2 class="text-xl font-bold text-content-accent mb-4 flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
            </svg>
            Análisis de Guerra de Alianzas (H2H)
        </h2>

        @if($configError)
            <div class="mb-4 bg-warning/10 border border-warning/30 rounded-lg p-4 text-warning text-sm">
                {{ $configError }}
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
            <div>
                <x-label for="startDate" value="Desde" />
                <x-input id="startDate" type="date" wire:model="startDate" class="mt-1 block w-full" />
                @error('startDate') <span class="text-error text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <x-label for="endDate" value="Hasta" />
                <x-input id="endDate" type="date" wire:model="endDate" class="mt-1 block w-full" />
                @error('endDate') <span class="text-error text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <x-label for="enemyAlliance" value="Alianza Enemiga" />
                <select id="enemyAlliance" wire:model="enemyAllianceId" class="mt-1 w-full bg-base-200 border border-base-300 rounded px-3 py-2 text-content-light focus:ring-primary focus:border-primary">
                    <option value="">— Seleccionar Alianza —</option>
                    @foreach($alliances as $alliance)
                        <option value="{{ $alliance->id }}">{{ $alliance->name ?: $alliance->id }}</option>
                    @endforeach
                </select>
                @error('enemyAllianceId') <span class="text-error text-xs">{{ $message }}</span> @enderror
            </div>

            <div>
                <x-button wire:click="analyze" wire:loading.attr="disabled" class="w-full justify-center py-2">
                    <span wire:loading.remove wire:target="analyze">Analizar Conflicto</span>
                    <span wire:loading wire:target="analyze">Analizando...</span>
                </x-button>
            </div>
        </div>
    </div>

    {{-- RESULTADOS --}}
    @if($isAnalyzed && !$configError)
        @if(empty($battleIds))
            <div class="bg-warning/10 border border-warning/30 rounded-lg p-8 text-center text-warning">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto mb-3 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <p class="text-lg font-semibold">No hubo enfrentamientos</p>
                <p class="text-sm mt-1">
                    No se encontraron batallas donde {{ $ourAllianceName }} y {{ $enemyAllianceName ?: 'la alianza enemiga' }}
                    coincidieran en esas fechas{{ $guildFilter !== '' ? ' con el gremio seleccionado' : '' }}.
                </p>
            </div>
        @else
            {{-- FILTRO POR GREMIO --}}
            <div class="bg-base-300 rounded-lg border border-base-300 p-4 mb-6 flex flex-wrap items-end justify-between gap-4">
                <div class="w-full md:w-80">
                    <x-label for="guildFilter" value="Filtrar por gremio (opcional)" />
                    <select id="guildFilter" wire:model.live="guildFilter" class="mt-1 w-full bg-base-200 border border-base-300 rounded px-3 py-2 text-content-light focus:ring-primary focus:border-primary">
                        <option value="">— Toda la alianza —</option>
                        @if(count($guildGroups['our']))
                            <optgroup label="{{ $ourAllianceName }}">
                                @foreach($guildGroups['our'] as $guild)
                                    <option value="our:{{ $guild['id'] }}">{{ $guild['name'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if(count($guildGroups['enemy']))
                            <optgroup label="{{ $enemyAllianceName }}">
                                @foreach($guildGroups['enemy'] as $guild)
                                    <option value="enemy:{{ $guild['id'] }}">{{ $guild['name'] }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                </div>
                <p class="text-sm text-content-light/60">
                    Enfrentamiento: <strong class="text-content-light">{{ $ourSideLabel }}</strong>
                    <span class="text-primary mx-1">vs</span>
                    <strong class="text-content-light">{{ $enemySideLabel }}</strong>
                    <span wire:loading wire:target="guildFilter" class="ml-2 text-xs text-content-light/50">filtrando…</span>
                </p>
            </div>

            {{-- SCOREBOARD --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                <div class="bg-base-300 rounded-lg border border-success/30 p-6 text-center">
                    <h3 class="text-sm font-semibold text-content-light/60 uppercase tracking-widest mb-2">{{ $ourSideLabel }}</h3>
                    <div class="text-5xl font-black text-success">{{ number_format($scoreboard['our_kills']) }}</div>
                    <div class="text-sm text-content-light/50 mt-2">{{ number_format($scoreboard['our_fame'], 0, ',', '.') }} Fama ganada</div>
                    <div class="text-xs text-content-light/40 mt-1">Avg IP: {{ $scoreboard['our_avg_ip'] }}</div>
                </div>

                <div class="flex items-center justify-center">
                    <div class="text-center">
                        <div class="text-xl font-bold text-content-accent bg-base-200 px-6 py-3 rounded-full border border-base-300">
                            K/D:
                            @php
                                $ratio = $scoreboard['enemy_kills'] > 0
                                    ? round($scoreboard['our_kills'] / $scoreboard['enemy_kills'], 2)
                                    : $scoreboard['our_kills'];
                            @endphp
                            <span class="{{ $ratio >= 1 ? 'text-success' : 'text-error' }}">{{ $ratio }}</span>
                        </div>
                        <p class="text-xs text-content-light/50 mt-2">{{ $battles->count() }} batallas en el periodo</p>
                    </div>
                </div>

                <div class="bg-base-300 rounded-lg border border-error/30 p-6 text-center">
                    <h3 class="text-sm font-semibold text-content-light/60 uppercase tracking-widest mb-2">{{ $enemySideLabel }}</h3>
                    <div class="text-5xl font-black text-error">{{ number_format($scoreboard['enemy_kills']) }}</div>
                    <div class="text-sm text-content-light/50 mt-2">{{ number_format($scoreboard['enemy_fame'], 0, ',', '.') }} Fama ganada</div>
                    <div class="text-xs text-content-light/40 mt-1">Avg IP: {{ $scoreboard['enemy_avg_ip'] }}</div>
                </div>
            </div>

            {{-- TOP PERFORMERS --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                {{-- Nuestros killers --}}
                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-primary/30 flex justify-between items-center">
                        <h3 class="font-semibold text-content-accent">🔥 Top {{ $ourSideLabel }} (Asesinos)</h3>
                        <span class="text-xs text-content-light/50">Kills al enemigo</span>
                    </div>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-base-200">
                            @forelse($topOurKillers as $index => $killer)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 text-content-light/50 w-8">{{ $index + 1 }}</td>
                                    <td class="px-4 py-2 font-medium text-content-light">
                                        {{ $killer->player_name }}
                                        <div class="text-xs text-content-light/40">{{ $killer->guild_name ?: 'Sin gremio' }}</div>
                                    </td>
                                    <td class="px-4 py-2 text-right font-bold text-success">{{ $killer->total }}</td>
                                    <td class="px-4 py-2 text-right text-xs text-accent">{{ number_format($killer->fame, 0, ',', '.') }} fame</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Killers enemigos --}}
                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-error/30 flex justify-between items-center">
                        <h3 class="font-semibold text-content-accent">☠️ Top {{ $enemySideLabel }} (Asesinos)</h3>
                        <span class="text-xs text-content-light/50">Kills a nuestro lado</span>
                    </div>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-base-200">
                            @forelse($topEnemyKillers as $index => $killer)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 text-content-light/50 w-8">{{ $index + 1 }}</td>
                                    <td class="px-4 py-2 font-medium text-content-light">
                                        {{ $killer->player_name }}
                                        <div class="text-xs text-content-light/40">{{ $killer->guild_name ?: 'Sin gremio' }}</div>
                                    </td>
                                    <td class="px-4 py-2 text-right font-bold text-error">{{ $killer->total }}</td>
                                    <td class="px-4 py-2 text-right text-xs text-accent">{{ number_format($killer->fame, 0, ',', '.') }} fame</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Nuestras víctimas --}}
                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-error/30 flex justify-between items-center">
                        <h3 class="font-semibold text-content-accent">🩸 {{ $ourSideLabel }} (Más bajas)</h3>
                        <span class="text-xs text-content-light/50">Mueren ante el enemigo</span>
                    </div>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-base-200">
                            @forelse($topOurVictims as $index => $victim)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 text-content-light/50 w-8">{{ $index + 1 }}</td>
                                    <td class="px-4 py-2 font-medium text-content-light">
                                        {{ $victim->player_name }}
                                        <div class="text-xs text-content-light/40">{{ $victim->guild_name ?: 'Sin gremio' }}</div>
                                    </td>
                                    <td class="px-4 py-2 text-right font-bold text-error">{{ $victim->total }} muertes</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Víctimas enemigas --}}
                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-success/30 flex justify-between items-center">
                        <h3 class="font-semibold text-content-accent">🎯 {{ $enemySideLabel }} (Más bajas)</h3>
                        <span class="text-xs text-content-light/50">Mueren ante nosotros</span>
                    </div>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-base-200">
                            @forelse($topEnemyVictims as $index => $victim)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 text-content-light/50 w-8">{{ $index + 1 }}</td>
                                    <td class="px-4 py-2 font-medium text-content-light">
                                        {{ $victim->player_name }}
                                        <div class="text-xs text-content-light/40">{{ $victim->guild_name ?: 'Sin gremio' }}</div>
                                    </td>
                                    <td class="px-4 py-2 text-right font-bold text-success">{{ $victim->total }} muertes</td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- DESGLOSE POR GREMIO --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-primary/30">
                        <h3 class="font-semibold text-content-accent">🛡️ Gremios de {{ $ourAllianceName }}</h3>
                    </div>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-content-light/60 uppercase border-b border-base-200">
                                <th class="px-4 py-2 text-left">Gremio</th>
                                <th class="px-3 py-2 text-right">Jugadores</th>
                                <th class="px-3 py-2 text-right">Kills</th>
                                <th class="px-3 py-2 text-right">Muertes</th>
                                <th class="px-3 py-2 text-right">K/D</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-base-200">
                            @forelse($ourGuildSummary as $guild)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 font-medium text-content-light">{{ $guild['guild_name'] }}</td>
                                    <td class="px-3 py-2 text-right text-content-light/70">{{ $guild['players'] }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-success">{{ number_format($guild['kills']) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-error">{{ number_format($guild['deaths']) }}</td>
                                    <td class="px-3 py-2 text-right text-content-light/70">{{ $guild['kd'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-base-300 rounded-lg border border-base-300">
                    <div class="px-4 py-3 border-b border-error/30">
                        <h3 class="font-semibold text-content-accent">⚔️ Gremios de {{ $enemyAllianceName }}</h3>
                    </div>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-content-light/60 uppercase border-b border-base-200">
                                <th class="px-4 py-2 text-left">Gremio</th>
                                <th class="px-3 py-2 text-right">Jugadores</th>
                                <th class="px-3 py-2 text-right">Kills</th>
                                <th class="px-3 py-2 text-right">Muertes</th>
                                <th class="px-3 py-2 text-right">K/D</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-base-200">
                            @forelse($enemyGuildSummary as $guild)
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 font-medium text-content-light">{{ $guild['guild_name'] }}</td>
                                    <td class="px-3 py-2 text-right text-content-light/70">{{ $guild['players'] }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-error">{{ number_format($guild['kills']) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-success">{{ number_format($guild['deaths']) }}</td>
                                    <td class="px-3 py-2 text-right text-content-light/70">{{ $guild['kd'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-4 text-center text-content-light/50">Sin datos</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- BATALLAS INVOLUCRADAS --}}
            <div class="bg-base-300 rounded-lg border border-base-300">
                <div class="px-4 py-3 border-b border-primary/30 flex justify-between items-center">
                    <h3 class="font-semibold text-content-accent">⚔️ Batallas del Conflicto</h3>
                    <span class="text-xs text-content-light/50">Solo kills cruzadas entre ambas alianzas</span>
                </div>
                <div class="w-full overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-content-light uppercase border-b border-base-200">
                                <th class="px-4 py-2 text-left">Fecha</th>
                                <th class="px-4 py-2 text-right">ID</th>
                                <th class="px-4 py-2 text-right">{{ $ourSideLabel }}</th>
                                <th class="px-4 py-2 text-right">{{ $enemySideLabel }}</th>
                                <th class="px-4 py-2 text-right">K/D</th>
                                <th class="px-4 py-2 text-right"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-base-200">
                            @foreach($battles as $battle)
                                @php
                                    $stats = $battleStats[$battle->id] ?? ['our_kills' => 0, 'enemy_kills' => 0];
                                    $battleRatio = $stats['enemy_kills'] > 0
                                        ? round($stats['our_kills'] / $stats['enemy_kills'], 2)
                                        : $stats['our_kills'];
                                @endphp
                                <tr class="hover:bg-base-200/30">
                                    <td class="px-4 py-2 text-content-light">{{ $battle->start_time?->format('d/m/Y H:i') }} UTC</td>
                                    <td class="px-4 py-2 text-right font-mono text-content-light/70">{{ $battle->id }}</td>
                                    <td class="px-4 py-2 text-right font-bold text-success">{{ number_format($stats['our_kills']) }}</td>
                                    <td class="px-4 py-2 text-right font-bold text-error">{{ number_format($stats['enemy_kills']) }}</td>
                                    <td class="px-4 py-2 text-right {{ $battleRatio >= 1 ? 'text-success' : 'text-error' }}">{{ $battleRatio }}</td>
                                    <td class="px-4 py-2 text-right">
                                        <a href="{{ route('battles.show', $battle->id) }}" class="text-primary hover:text-accent text-xs">Ver →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
