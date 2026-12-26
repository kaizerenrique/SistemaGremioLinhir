@php
    $formatDecimal = fn ($value, $decimals = 2) => rtrim(rtrim(number_format((float) $value, $decimals, '.', ''), '0'), '.');
    $formatSilver = fn ($value) => number_format((float) $value);
    $iconUrl = fn (string $unique) => "https://gameinfo.albiononline.com/api/gameinfo/items/{$unique}/?size=48";
    $tipos = [];
    foreach ($recetas as $claveReceta => $datosReceta) {
        $tipos[$datosReceta['specialty']][$claveReceta] = $datosReceta;
    }
@endphp

<div class="max-w-7xl mx-auto sm:px-6 lg:px-8 py-8">
    <div class="bg-base-300 sm:rounded-lg" x-data="{ tab: 'resultado', niveles: false }">
        <!-- Encabezado -->
        <div class="flex flex-wrap items-center px-4 py-2 gap-2">
            <div class="relative w-full max-w-full flex-grow flex-1">
                <h3 class="font-semibold text-base text-content-light leading-tight">
                    Calculadora de Cocina
                </h3>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <label for="receta" class="text-sm text-content-light">{{ __('Receta') }}</label>
                <select id="receta" wire:model.live="receta"
                        class="max-w-full bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    @foreach($tipos as $especialidad => $recetasTipo)
                        <optgroup label="{{ $especialidades[$especialidad] ?? $especialidad }}">
                            @foreach($recetasTipo as $key => $item)
                                <option value="{{ $key }}">{{ $item['name'] }}{{ $item['enchantment'] > 0 ? ' .'.$item['enchantment'] : '' }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <label for="crafteos" class="ml-2 text-sm text-content-light">{{ __('Crafteos') }}</label>
                <input id="crafteos" type="number" min="1" wire:model.live.debounce.500ms="crafteos"
                       class="w-20 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                <button wire:click="actualizarPrecios"
                        class="ml-2 text-sm bg-primary/20 text-primary px-3 py-1 rounded hover:bg-primary/30 transition-colors">
                    {{ __('Actualizar precios') }}
                </button>
                <button wire:click="resetear"
                        class="text-sm bg-primary/20 text-primary px-3 py-1 rounded hover:bg-primary/30 transition-colors">
                    Resetear
                </button>
            </div>
        </div>

        <!-- Configuración -->
        <div class="flex flex-wrap items-center px-4 py-2 bg-base-200/50">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                <div class="flex items-center">
                    <x-checkbox name="premium" wire:model.live="premium" />
                    <span class="ml-2 text-sm text-content-light">{{ __('Premium') }}</span>
                    <span class="ml-2 text-sm text-content-light">{{ __('Impuesto:') }} {{ $formatDecimal($impuesto) }}%</span>
                </div>

                <div class="flex items-center">
                    <x-checkbox name="foco" wire:model.live="foco" />
                    <span class="ml-2 text-sm text-content-light">{{ __('Uso Foco') }}</span>
                </div>

                <div class="flex items-center">
                    <x-checkbox name="bonoCiudad" wire:model.live="bonoCiudad" />
                    <span class="ml-2 text-sm text-content-light">{{ __('Bono de ciudad') }}</span>
                </div>

                <div class="flex items-center gap-2">
                    <label for="modoVenta" class="text-sm text-content-light">{{ __('Tipo de venta') }}</label>
                    <select id="modoVenta" wire:model.live="modoVenta"
                            class="bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                        <option value="{{ \App\Services\Cooking\CookingCalculator::SALE_ORDER }}">{{ __('Orden de venta (+2.5%)') }}</option>
                        <option value="{{ \App\Services\Cooking\CookingCalculator::SALE_DIRECT }}">{{ __('Venta directa') }}</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <label for="tarifaEstacion" class="text-sm text-content-light">{{ __('Estación') }}</label>
                    <input id="tarifaEstacion" type="number" min="0" wire:model.live.debounce.500ms="tarifaEstacion"
                           class="w-24 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    <span class="text-xs text-content-light/70">{{ __('plata / 100 nutrición') }}</span>
                </div>

                <button type="button" @click="niveles = !niveles"
                        class="text-sm text-primary hover:text-content-accent transition-colors">
                    <span x-text="niveles ? 'Ocultar especialidades' : 'Especialidades'"></span>
                </button>
            </div>
        </div>

        <!-- Niveles de especialidad -->
        <div x-show="niveles" x-cloak class="px-4 py-3 bg-base-200/30 border-t border-primary/20">
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                @foreach($especialidades as $key => $label)
                    <label class="text-xs text-content-light">
                        {{ $label }}
                        <input type="number" min="1" max="100"
                               wire:model.live.debounce.500ms="niveles.{{ $key }}"
                               class="mt-1 w-full bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    </label>
                @endforeach
            </div>
        </div>

        <!-- Pestañas -->
        <div class="flex flex-wrap gap-1 px-4 pt-3 border-b border-primary/30">
            <button type="button" @click="tab = 'resultado'"
                    :class="tab === 'resultado' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Resultado') }}</button>
            <button type="button" @click="tab = 'compras'"
                    :class="tab === 'compras' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Lista de compras') }}</button>
            <button type="button" @click="tab = 'power'"
                    :class="tab === 'power' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Power Level') }}</button>
        </div>

        @if($seleccion !== [])
            <!-- Resultado -->
            <div x-show="tab === 'resultado'" class="w-full">
                <div class="flex flex-wrap gap-4 px-4 py-3 bg-base-200/30 border-b border-primary/20">
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Costo unitario') }}</span>
                        <span class="font-semibold">{{ $formatSilver($seleccion['unit_cost']) }}</span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Profit unitario') }}</span>
                        <span class="font-semibold {{ $seleccion['unit_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                            {{ $formatSilver($seleccion['unit_profit']) }}
                        </span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Profit total') }}</span>
                        <span class="font-semibold {{ $seleccion['total_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                            {{ $formatSilver($seleccion['total_profit']) }}
                        </span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Plata / Foco') }}</span>
                        <span class="font-semibold">
                            {{ $seleccion['silver_per_focus'] === null ? '-' : $formatDecimal($seleccion['silver_per_focus'], 3) }}
                        </span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Foco total') }}</span>
                        <span class="font-semibold">{{ $formatSilver($seleccion['total_focus']) }}</span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Retorno de recursos') }}</span>
                        <span class="font-semibold">{{ $formatDecimal($seleccion['rrr'] * 100) }}%</span>
                    </div>
                    <div class="text-sm text-content-light">
                        <span class="block text-xs text-content-light/70">{{ __('Inversión total') }}</span>
                        <span class="font-semibold">{{ $formatSilver($seleccion['investment']) }}</span>
                    </div>
                </div>

                <!-- Variantes de la receta -->
                <div class="w-full overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                                <th class="px-4 py-3">{{ __('Plato') }}</th>
                                <th class="px-4 py-3">{{ __('Unidades') }}</th>
                                <th class="px-4 py-3">{{ __('Costo unitario') }}</th>
                                <th class="px-4 py-3">{{ __('Precio venta') }}</th>
                                <th class="px-4 py-3">{{ __('Profit unitario') }}</th>
                                <th class="px-4 py-3">{{ __('Profit lote') }}</th>
                                <th class="px-4 py-3">{{ __('Profit total') }}</th>
                                <th class="px-4 py-3">{{ __('Plata / Foco') }}</th>
                            </tr>
                        </thead>
                        <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                            @foreach($familia as $key => $item)
                                <tr wire:key="familia-{{ $key }}"
                                    class="text-content-light transition-colors {{ $key === $receta ? 'bg-primary/10' : 'hover:bg-base-200/50' }}">
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <img src="{{ $iconUrl($key) }}" alt="{{ $item['label'] }}" class="w-8 h-8 rounded">
                                            <span>{{ $item['label'] }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $item['output'] }}</td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($item['unit_cost']) }}</td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <x-input class="block w-28" type="number" min="0"
                                                 name="preciosVenta[{{ $key }}]"
                                                 wire:model.live.debounce.500ms="preciosVenta.{{ $key }}" />
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap font-semibold {{ $item['unit_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                        {{ $formatSilver($item['unit_profit']) }}
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap {{ $item['batch_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                        {{ $formatSilver($item['batch_profit']) }}
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap font-semibold {{ $item['total_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                        {{ $formatSilver($item['total_profit']) }}
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        {{ $item['silver_per_focus'] === null ? '-' : $formatDecimal($item['silver_per_focus'], 3) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Ingredientes de la receta -->
                <div class="px-4 py-2 bg-base-200/50 border-t border-primary/30">
                    <span class="text-sm font-semibold text-content-light">{{ __('Ingredientes por lote') }}</span>
                    <span class="text-xs text-content-light/70">({{ $seleccion['label'] }} · {{ $seleccion['units'] }} {{ __('unidades') }})</span>
                </div>
                <div class="w-full overflow-x-auto">
                    <table class="w-full">
                        <thead>
                            <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                                <th class="px-4 py-3">{{ __('Ingrediente') }}</th>
                                <th class="px-4 py-3">{{ __('Cantidad') }}</th>
                                <th class="px-4 py-3">{{ __('Precio unitario') }}</th>
                                <th class="px-4 py-3">{{ __('Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                            @foreach($seleccion['ingredient_rows'] as $fila)
                                <tr wire:key="ingrediente-{{ $fila['key'] }}" class="hover:bg-base-200/50 transition-colors">
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <div class="flex items-center gap-2">
                                            <img src="{{ $iconUrl($fila['key']) }}" alt="{{ $fila['name'] }}" class="w-8 h-8 rounded">
                                            <span>{{ $fila['name'] }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $fila['quantity'] }}</td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">
                                        <x-input class="block w-28" type="number" min="0"
                                                 name="precios[{{ $fila['key'] }}]"
                                                 wire:model.live.debounce.500ms="precios.{{ $fila['key'] }}" />
                                    </td>
                                    <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($fila['row_total']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-base-200/40">
                                <td class="px-4 py-2 text-xs" colspan="3">{{ __('Comisión de estación (por lote)') }}</td>
                                <td class="px-4 py-2 text-xs">{{ $formatSilver($seleccion['station_fee']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Lista de compras -->
            <div x-show="tab === 'compras'" class="w-full">
                @if($compras !== null)
                    <div class="w-full overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                                    <th class="px-4 py-3">{{ __('Ingrediente') }}</th>
                                    <th class="px-4 py-3">{{ __('Cantidad a comprar') }}</th>
                                    <th class="px-4 py-3">{{ __('Precio unitario') }}</th>
                                    <th class="px-4 py-3">{{ __('Total') }}</th>
                                </tr>
                            </thead>
                            <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                                @foreach($compras['rows'] as $fila)
                                    <tr wire:key="compra-{{ $fila['key'] }}" class="hover:bg-base-200/50 transition-colors">
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <img src="{{ $iconUrl($fila['key']) }}" alt="{{ $fila['name'] }}" class="w-8 h-8 rounded">
                                                <span>{{ $fila['name'] }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatDecimal($fila['quantity']) }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($fila['unit_price']) }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($fila['total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-base-200/50 border-t border-primary/30 text-sm text-content-light">
                        <div>
                            <span class="font-semibold">{{ __('Materiales:') }}</span>
                            {{ $formatSilver($compras['materials']) }}
                        </div>
                        <div>
                            <span class="font-semibold">{{ __('Comisiones:') }}</span>
                            {{ $formatSilver($compras['station_fees']) }}
                        </div>
                        <div>
                            <span class="font-semibold">{{ __('Inversión total:') }}</span>
                            <span class="font-bold">{{ $formatSilver($compras['total']) }}</span>
                        </div>
                        <div class="text-xs bg-primary/10 text-primary px-2 py-1 rounded-full">
                            {{ $crafteos }} {{ __('crafteos') }} · {{ $formatDecimal($seleccion['rrr'] * 100) }}% {{ __('retorno') }}
                        </div>
                    </div>
                @endif
            </div>

            <!-- Power Level -->
            <div x-show="tab === 'power'" class="w-full">
                @if($maestria !== null)
                    <div class="flex flex-wrap items-end gap-4 px-4 py-3 bg-base-200/30 border-b border-primary/20">
                        <label class="text-xs text-content-light">
                            {{ __('Nivel actual') }}
                            <input type="number" min="1" max="100" wire:model.live.debounce.500ms="nivelMaestria"
                                   class="mt-1 w-20 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                        </label>
                        <label class="text-xs text-content-light">
                            {{ __('Fama actual') }}
                            <input type="number" min="0" wire:model.live.debounce.500ms="famaActual"
                                   class="mt-1 w-32 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                        </label>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Fama restante') }}</span>
                            <span class="font-semibold">{{ $formatSilver($maestria['remaining_fame']) }}</span>
                        </div>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Fama por crafteo') }}</span>
                            <span class="font-semibold">{{ $formatSilver($maestria['fame_per_craft']) }}</span>
                        </div>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Crafteos necesarios') }}</span>
                            <span class="font-semibold">{{ $formatSilver($maestria['crafts_needed']) }}</span>
                        </div>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Plata necesaria') }}</span>
                            <span class="font-semibold">{{ $formatSilver($maestria['silver_needed']) }}</span>
                        </div>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Plata / Fama') }}</span>
                            <span class="font-semibold">
                                {{ $maestria['silver_per_fame'] === null ? '-' : $formatDecimal($maestria['silver_per_fame'], 3) }}
                            </span>
                        </div>
                        <div class="text-sm text-content-light">
                            <span class="block text-xs text-content-light/70">{{ __('Foco necesario') }}</span>
                            <span class="font-semibold">{{ $formatSilver($maestria['focus_needed']) }}</span>
                        </div>
                    </div>
                @endif

                <div x-data="{ filtro: '' }">
                    <div class="px-4 py-2 bg-base-200/50 border-b border-primary/30 flex flex-wrap items-center gap-3">
                        <span class="text-sm font-semibold text-content-light">{{ __('Plata por fama') }}</span>
                        <input type="text" x-model="filtro" placeholder="{{ __('Filtrar receta...') }}"
                               class="w-48 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    </div>

                    <div class="w-full overflow-x-auto max-h-96 overflow-y-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                                    <th class="px-4 py-3">{{ __('Plato') }}</th>
                                    <th class="px-4 py-3">{{ __('Especialidad') }}</th>
                                    <th class="px-4 py-3">{{ __('T') }}</th>
                                    <th class="px-4 py-3">{{ __('Fama') }}</th>
                                    <th class="px-4 py-3">{{ __('Costo lote') }}</th>
                                    <th class="px-4 py-3">{{ __('Plata / Fama') }}</th>
                                </tr>
                            </thead>
                            <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                                @foreach($ranking as $fila)
                                    <tr wire:key="ranking-{{ $fila['key'] }}"
                                        x-show="filtro === '' || @js(mb_strtolower($fila['label'])).includes(filtro.toLowerCase())"
                                        class="hover:bg-base-200/50 transition-colors {{ $fila['key'] === $receta ? 'bg-primary/10' : '' }}">
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <img src="{{ $iconUrl($fila['key']) }}" alt="{{ $fila['label'] }}" class="w-8 h-8 rounded">
                                                <span>{{ $fila['label'] }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $fila['specialty_label'] }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">T{{ $fila['tier'] }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($fila['fame']) }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap">{{ $formatSilver($fila['batch_cost']) }}</td>
                                        <td class="px-4 py-3 text-xs whitespace-nowrap font-semibold">{{ $formatDecimal($fila['silver_per_fame'], 3) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @else
            <div class="px-4 py-6 text-sm text-content-light">
                {{ __('Selecciona una receta para calcular.') }}
            </div>
        @endif

        @if($preciosActualizados !== null)
            <div class="px-4 py-2 text-xs text-content-light/70 border-t border-primary/20">
                {{ __('Precios actualizados desde el mercado: :count', ['count' => $preciosActualizados]) }}
            </div>
        @endif
    </div>
</div>
