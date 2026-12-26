@php
    $formatDecimal = fn ($value, $decimals = 2) => rtrim(rtrim(number_format((float) $value, $decimals, '.', ''), '0'), '.');
@endphp

<div class="max-w-7xl mx-auto sm:px-6 lg:px-8 py-8">
    <div class="bg-base-300 sm:rounded-lg">
        <!-- Encabezado con controles -->
        <div class="flex flex-wrap items-center px-4 py-2 gap-2">
            <div class="relative w-full max-w-full flex-grow flex-1">
                <h3 class="font-semibold text-base text-content-light leading-tight">
                    Calculadora de Cultivos
                </h3>
            </div>
            <div class="relative w-full max-w-full flex-grow flex-1 text-right mt-1">
                <span class="ml-2 text-sm text-content-light">{{ __('Parcelas') }}</span>
                <select wire:model.live="parcelas"
                        class="ml-2 w-16 bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                    @for($i = (int) config('farming.plots.min', 1); $i <= (int) config('farming.plots.max', 16); $i++)
                        <option value="{{ $i }}">{{ $i }}</option>
                    @endfor
                </select>
            </div>
        </div>

        <!-- Configuración rápida -->
        <div class="flex flex-wrap items-center px-4 py-2 bg-base-200/50">
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                <div class="flex items-center">
                    <x-checkbox name="premium" wire:model.live="premium" />
                    <span class="ml-2 text-sm text-content-light">{{ __('Premium') }}</span>
                    <span class="ml-2 text-sm text-content-light">{{ __('Impuesto:') }} {{ $formatDecimal($imp) }}%</span>
                </div>

                <div class="flex items-center">
                    <x-checkbox name="foco" wire:model.live="foco" />
                    <span class="ml-2 text-sm text-content-light">{{ __('Uso Foco') }}</span>
                </div>

                <div class="flex items-center gap-2">
                    <label for="ciudadIsla" class="text-sm text-content-light">{{ __('Ciudad de la isla') }}</label>
                    <select id="ciudadIsla" wire:model.live="ciudadIsla"
                            class="bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                        <option value="">{{ __('Sin bono') }}</option>
                        @foreach($ciudades as $ciudad)
                            <option value="{{ $ciudad }}">{{ $ciudad }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <label for="modoVenta" class="text-sm text-content-light">{{ __('Tipo de venta') }}</label>
                    <select id="modoVenta" wire:model.live="modoVenta"
                            class="bg-base-100 border border-primary/30 rounded-md px-2 py-1 text-content-light text-sm focus:border-primary focus:ring-primary">
                        <option value="{{ \App\Services\Farming\CropCalculator::SALE_ORDER }}">{{ __('Orden de venta (+2.5%)') }}</option>
                        <option value="{{ \App\Services\Farming\CropCalculator::SALE_DIRECT }}">{{ __('Venta directa') }}</option>
                    </select>
                </div>

                <div class="flex items-center">
                    <button wire:click="resetear" class="text-sm bg-primary/20 text-primary px-3 py-1 rounded hover:bg-primary/30 transition-colors">
                        Resetear
                    </button>
                </div>
            </div>
        </div>

        <!-- Tabla de Cultivos -->
        <div class="w-full overflow-hidden rounded-lg shadow-xs">
            <div class="w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-xs font-semibold tracking-wide text-left bg-base-300 text-content-light uppercase border-b border-primary/30">
                            <th class="px-4 py-3">Ciudad</th>
                            <th class="px-4 py-3">Semilla</th>
                            <th class="px-4 py-3">Precio Semilla</th>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3">Precio Producto</th>
                            <th class="px-4 py-3">Cosecha</th>
                            <th class="px-4 py-3">% Retorno</th>
                            <th class="px-4 py-3">Semillas Ret.</th>
                            <th class="px-4 py-3">Profit</th>
                        </tr>
                    </thead>
                    <tbody class="text-content-light bg-base-300 divide-y divide-primary/30">
                        @foreach($grupos as $grupo => $cultivos)
                            @if($grupo === 'special')
                                <tr class="bg-base-200/70">
                                    <td colspan="9" class="px-4 py-2 text-center">
                                        <span class="text-sm font-semibold text-content-light">Cultivos Especiales</span>
                                    </td>
                                </tr>
                            @endif

                            @foreach($cultivos as $key => $cultivo)
                                <tr class="text-content-light hover:bg-base-200/50 transition-colors">
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        {{ $cultivo['bonus_city'] }}
                                        @if($cultivo['has_city_bonus'])
                                            <span class="ml-1 text-[10px] font-semibold text-green-500">+10%</span>
                                        @endif
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        <div class="flex items-center gap-2">
                                            <img src="{{ asset($cultivo['seed_image']) }}"
                                                 alt="{{ $cultivo['name'] }}"
                                                 class="w-8 h-8 rounded"
                                                 title="{{ $cultivo['name'] }}">
                                            <span class="hidden md:inline">{{ $cultivo['name'] }}</span>
                                        </div>
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        <x-input class="block w-full" type="number"
                                                 name="precios[{{ $key }}][seed]"
                                                 wire:model.live.debounce.500ms="precios.{{ $key }}.seed"
                                                 min="0" />
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        <img src="{{ asset($cultivo['product_image']) }}"
                                             alt="{{ $cultivo['name'] }}"
                                             class="w-8 h-8 rounded mx-auto">
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        <x-input class="block w-full" type="number"
                                                 name="precios[{{ $key }}][product]"
                                                 wire:model.live.debounce.500ms="precios.{{ $key }}.product"
                                                 min="0" />
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        {{ number_format($cultivo['yield'], 1) }}
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        {{ $formatDecimal($cultivo['seed_return']) }}%
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left">
                                        {{ $formatDecimal($cultivo['seeds_returned']) }}
                                    </td>
                                    <td class="border-t-0 px-4 align-middle border-l-0 border-r-0 text-xs whitespace-nowrap p-4 text-left font-semibold {{ $cultivo['profit'] >= 0 ? 'text-green-500' : 'text-red-500' }}">
                                        {{ number_format($cultivo['profit']) }}
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Resumen Total -->
        <div class="flex flex-wrap items-center px-4 py-3 bg-base-200/50 border-t border-primary/30">
            <div class="flex flex-wrap justify-between items-center w-full gap-3">
                <div class="text-sm text-content-light">
                    <span class="font-semibold">Profit Total: </span>
                    <span class="{{ $resumen['total_profit'] >= 0 ? 'text-green-500' : 'text-red-500' }} font-bold">
                        {{ number_format($resumen['total_profit']) }}
                    </span>
                </div>
                <div class="text-sm text-content-light">
                    <span class="font-semibold">Profit/Día: </span>
                    <span class="{{ $resumen['profit_per_day'] >= 0 ? 'text-green-500' : 'text-red-500' }} font-bold">
                        {{ number_format($resumen['profit_per_day']) }}
                    </span>
                    <span class="text-xs text-content-light/70">({{ $resumen['growth_hours'] }}h por cosecha)</span>
                </div>
                <div class="text-sm text-content-light">
                    <span class="font-semibold">Semillas Totales: </span>
                    <span class="font-bold">{{ $spots }}</span>
                </div>
                <div class="text-sm text-content-light">
                    <span class="font-semibold">Configuración: </span>
                    <span class="text-xs bg-primary/10 text-primary px-2 py-1 rounded-full">
                        {{ $premium ? 'Premium' : 'Básico' }} •
                        {{ $ciudadIsla !== '' ? 'Isla: '.$ciudadIsla : 'Sin bono de ciudad' }} •
                        {{ $foco ? 'Con Foco' : 'Sin Foco' }} •
                        {{ $modoVenta === \App\Services\Farming\CropCalculator::SALE_DIRECT ? 'Venta directa' : 'Orden de venta' }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>
