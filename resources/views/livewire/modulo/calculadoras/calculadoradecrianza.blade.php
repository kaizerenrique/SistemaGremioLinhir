@php
    $formatDecimal = fn ($value, $decimals = 2) => rtrim(rtrim(number_format((float) $value, $decimals, '.', ''), '0'), '.');
    $formatSilver = fn ($value) => number_format((float) $value);
    $iconUrl = fn (?string $unique) => $unique === null
        ? ''
        : "https://gameinfo.albiononline.com/api/gameinfo/items/{$unique}/?size=48";
    $celdaItem = 'border-t-0 px-4 align-middle text-xs whitespace-nowrap p-4 text-left';
@endphp

<div class="max-w-7xl mx-auto sm:px-6 lg:px-8 py-8">
    <div class="bg-base-300 sm:rounded-lg" x-data="{ tab: '{{ \App\Services\Farming\AnimalCalculator::MODEL_BREEDING }}' }">
        <!-- Encabezado -->
        <div class="flex flex-wrap items-center px-4 py-2 gap-2">
            <div class="relative w-full max-w-full flex-grow flex-1">
                <h3 class="font-semibold text-base text-content-light leading-tight">
                    Calculadora de Crianza
                </h3>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <label for="parcelas" class="text-sm text-content-light">{{ __('Parcelas') }}</label>
                <select id="parcelas" wire:model.live="parcelas"
                        class="w-16 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    @for($i = (int) config('crianza.plots.min', 1); $i <= (int) config('crianza.plots.max', 16); $i++)
                        <option value="{{ $i }}">{{ $i }}</option>
                    @endfor
                </select>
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
                        <option value="{{ \App\Services\Farming\AnimalCalculator::SALE_ORDER }}">{{ __('Orden de venta (+2.5%)') }}</option>
                        <option value="{{ \App\Services\Farming\AnimalCalculator::SALE_DIRECT }}">{{ __('Venta directa') }}</option>
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <label for="tarifaEstacion" class="text-sm text-content-light">{{ __('Estación') }}</label>
                    <input id="tarifaEstacion" type="number" min="0" wire:model.live.debounce.500ms="tarifaEstacion"
                           class="w-24 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    <span class="text-xs text-content-light/70">{{ __('plata / 100 nutrición') }}</span>
                </div>
            </div>
        </div>

        <!-- Pestañas -->
        <div class="flex flex-wrap gap-1 px-4 pt-3 border-b border-primary/30">
            <button type="button" @click="tab = '{{ \App\Services\Farming\AnimalCalculator::MODEL_BREEDING }}'"
                    :class="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_BREEDING }}' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Crianza') }}</button>
            <button type="button" @click="tab = '{{ \App\Services\Farming\AnimalCalculator::MODEL_BUTCHER }}'"
                    :class="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_BUTCHER }}' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Carnicería') }}</button>
            <button type="button" @click="tab = '{{ \App\Services\Farming\AnimalCalculator::MODEL_PRODUCT }}'"
                    :class="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_PRODUCT }}' ? 'bg-primary/20 text-primary' : 'text-content-light hover:bg-base-200/60'"
                    class="px-3 py-1 rounded-t text-sm transition-colors">{{ __('Productos') }}</button>
        </div>

        <!-- Crianza: vender adultos -->
        <div x-show="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_BREEDING }}'" class="w-full">
            <div class="w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                            <th class="px-4 py-3">{{ __('Tier') }}</th>
                            <th class="px-4 py-3">{{ __('Cría') }}</th>
                            <th class="px-4 py-3">{{ __('Precio cría') }}</th>
                            <th class="px-4 py-3">{{ __('Adulto') }}</th>
                            <th class="px-4 py-3">{{ __('Precio adulto') }}</th>
                            <th class="px-4 py-3">{{ __('Comida') }}</th>
                            <th class="px-4 py-3">{{ __('Precio comida') }}</th>
                            <th class="px-4 py-3">{{ __('Crías nuevas') }}</th>
                            <th class="px-4 py-3">{{ __('Profit diario') }}</th>
                        </tr>
                    </thead>
                    <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                        @foreach($resultados as $key => $fila)
                            <tr wire:key="crianza-{{ $key }}" class="hover:bg-base-200/50 transition-colors">
                                <td class="{{ $celdaItem }} font-semibold">{{ $fila['label'] }}</td>
                                <td class="{{ $celdaItem }}">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ $iconUrl($fila['items']['baby']['id']) }}" alt="{{ $fila['items']['baby']['name'] }}" class="w-8 h-8 rounded">
                                        <span class="hidden lg:inline">{{ $fila['items']['baby']['name'] }}</span>
                                    </div>
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][baby]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.baby" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ $iconUrl($fila['items']['grown']['id']) }}" alt="{{ $fila['items']['grown']['name'] }}" class="w-8 h-8 rounded">
                                        <span class="hidden lg:inline">{{ $fila['items']['grown']['name'] }}</span>
                                    </div>
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][grown]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.grown" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ $iconUrl($fila['items']['food']['id']) }}" alt="{{ $fila['items']['food']['name'] }}" class="w-8 h-8 rounded">
                                        <span class="hidden lg:inline">{{ $fila['items']['food']['name'] }}</span>
                                    </div>
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][food]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.food" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    {{ $formatDecimal($fila['new_babies']) }}
                                    <span class="text-content-light/60">({{ $formatDecimal($fila['offspring']) }}%)</span>
                                </td>
                                <td class="{{ $celdaItem }} font-semibold {{ $fila[\App\Services\Farming\AnimalCalculator::MODEL_BREEDING]['profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                    {{ $formatSilver($fila[\App\Services\Farming\AnimalCalculator::MODEL_BREEDING]['profit']) }}
                                </td>
                            </tr>
                        @endforeach
                        <tr class="bg-base-200/40">
                            <td class="px-4 py-2 text-xs font-semibold" colspan="8">{{ __('Profit diario total') }}</td>
                            <td class="px-4 py-2 text-xs font-bold {{ $resumen[\App\Services\Farming\AnimalCalculator::MODEL_BREEDING] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                {{ $formatSilver($resumen[\App\Services\Farming\AnimalCalculator::MODEL_BREEDING]) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Carnicería: descuartizar el adulto -->
        <div x-show="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_BUTCHER }}'" class="w-full">
            <div class="w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                            <th class="px-4 py-3">{{ __('Tier') }}</th>
                            <th class="px-4 py-3">{{ __('Carne') }}</th>
                            <th class="px-4 py-3">{{ __('Unidades') }}</th>
                            <th class="px-4 py-3">{{ __('Precio carne') }}</th>
                            <th class="px-4 py-3">{{ __('Precio cría') }}</th>
                            <th class="px-4 py-3">{{ __('Precio comida') }}</th>
                            <th class="px-4 py-3">{{ __('Profit diario') }}</th>
                        </tr>
                    </thead>
                    <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                        @foreach($resultados as $key => $fila)
                            <tr wire:key="carniceria-{{ $key }}" class="hover:bg-base-200/50 transition-colors">
                                <td class="{{ $celdaItem }} font-semibold">{{ $fila['label'] }}</td>
                                <td class="{{ $celdaItem }}">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ $iconUrl($fila['items']['meat']['id']) }}" alt="{{ $fila['items']['meat']['name'] }}" class="w-8 h-8 rounded">
                                        <span class="hidden lg:inline">{{ $fila['items']['meat']['name'] }}</span>
                                    </div>
                                </td>
                                <td class="{{ $celdaItem }}">{{ $formatDecimal($fila[\App\Services\Farming\AnimalCalculator::MODEL_BUTCHER]['units']) }}</td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][meat]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.meat" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][baby]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.baby" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][food]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.food" />
                                </td>
                                <td class="{{ $celdaItem }} font-semibold {{ $fila[\App\Services\Farming\AnimalCalculator::MODEL_BUTCHER]['profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                    {{ $formatSilver($fila[\App\Services\Farming\AnimalCalculator::MODEL_BUTCHER]['profit']) }}
                                </td>
                            </tr>
                        @endforeach
                        <tr class="bg-base-200/40">
                            <td class="px-4 py-2 text-xs font-semibold" colspan="6">{{ __('Profit diario total') }}</td>
                            <td class="px-4 py-2 text-xs font-bold {{ $resumen[\App\Services\Farming\AnimalCalculator::MODEL_BUTCHER] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                {{ $formatSilver($resumen[\App\Services\Farming\AnimalCalculator::MODEL_BUTCHER]) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Productos: huevos y leche -->
        <div x-show="tab === '{{ \App\Services\Farming\AnimalCalculator::MODEL_PRODUCT }}'" class="w-full">
            <div class="w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                            <th class="px-4 py-3">{{ __('Tier') }}</th>
                            <th class="px-4 py-3">{{ __('Producto') }}</th>
                            <th class="px-4 py-3">{{ __('Unidades') }}</th>
                            <th class="px-4 py-3">{{ __('Precio producto') }}</th>
                            <th class="px-4 py-3">{{ __('Precio comida') }}</th>
                            <th class="px-4 py-3">{{ __('Profit diario') }}</th>
                        </tr>
                    </thead>
                    <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                        @foreach($resultados as $key => $fila)
                            @continue($fila[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT] === null)
                            <tr wire:key="productos-{{ $key }}" class="hover:bg-base-200/50 transition-colors">
                                <td class="{{ $celdaItem }} font-semibold">{{ $fila['label'] }}</td>
                                <td class="{{ $celdaItem }}">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ $iconUrl($fila['items']['product']['id']) }}" alt="{{ $fila['items']['product']['name'] }}" class="w-8 h-8 rounded">
                                        <span class="hidden lg:inline">{{ $fila['items']['product']['name'] }}</span>
                                    </div>
                                </td>
                                <td class="{{ $celdaItem }}">{{ $formatDecimal($fila[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT]['units']) }}</td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][product]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.product" />
                                </td>
                                <td class="{{ $celdaItem }}">
                                    <x-input class="block w-24" type="number" min="0"
                                             name="precios[{{ $key }}][food]"
                                             wire:model.live.debounce.500ms="precios.{{ $key }}.food" />
                                </td>
                                <td class="{{ $celdaItem }} font-semibold {{ $fila[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT]['profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                    {{ $formatSilver($fila[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT]['profit']) }}
                                </td>
                            </tr>
                        @endforeach
                        <tr class="bg-base-200/40">
                            <td class="px-4 py-2 text-xs font-semibold" colspan="5">{{ __('Profit diario total') }}</td>
                            <td class="px-4 py-2 text-xs font-bold {{ $resumen[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                {{ $formatSilver($resumen[\App\Services\Farming\AnimalCalculator::MODEL_PRODUCT]) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Resumen -->
        <div class="flex flex-wrap items-center px-4 py-3 bg-base-200/50 border-t border-primary/30">
            <div class="flex flex-wrap justify-between items-center w-full gap-3">
                <div class="text-sm text-content-light">
                    <span class="font-semibold">{{ __('Animales:') }}</span>
                    <span class="font-bold">{{ $animales }}</span>
                    <span class="text-xs text-content-light/70">({{ (int) $parcelas }} {{ __('parcelas') }} × {{ (int) config('crianza.slots_per_plot', 9) }})</span>
                </div>
                <div class="text-sm text-content-light">
                    <span class="font-semibold">{{ __('Comida diaria:') }}</span>
                    <span class="font-bold">{{ $formatDecimal($comida) }}</span>
                    <span class="text-xs text-content-light/70">{{ __('unidades') }}</span>
                </div>
                <div class="text-sm text-content-light">
                    <span class="font-semibold">{{ __('Configuración:') }}</span>
                    <span class="text-xs bg-primary/10 text-primary px-2 py-1 rounded-full">
                        {{ $premium ? 'Premium' : 'Básico' }} •
                        {{ $foco ? 'Con Foco' : 'Sin Foco' }} •
                        {{ $bonoCiudad ? 'Con bono de ciudad' : 'Sin bono de ciudad' }} •
                        {{ $modoVenta === \App\Services\Farming\AnimalCalculator::SALE_DIRECT ? 'Venta directa' : 'Orden de venta' }}
                    </span>
                </div>
            </div>
        </div>

        @if($preciosActualizados !== null)
            <div class="px-4 py-2 text-xs text-content-light/70 border-t border-primary/20">
                {{ __('Precios actualizados desde el mercado: :count', ['count' => $preciosActualizados]) }}
            </div>
        @endif

        <div class="px-4 py-2 text-xs text-content-light/70 border-t border-primary/20">
            {{ __('Profit diario calculado sobre los animales de todas las parcelas. La carnicería descuenta la tarifa de estación y los productos solo restan la comida.') }}
        </div>
    </div>
</div>
