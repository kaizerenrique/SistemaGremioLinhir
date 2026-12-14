@props(['valuation' => null, 'compact' => false, 'label' => 'Valor referencia'])

@php
    $confidenceLabels = [
        'alta' => 'confianza alta',
        'media' => 'confianza media',
        'baja' => 'confianza baja',
    ];

    $basisLabels = [
        'cities' => 'Mediana de ofertas de ciudades',
        'mixed' => 'Ciudades con respaldo del Black Market',
        'black_market' => 'Black Market (sin ofertas de ciudades)',
    ];
@endphp

@if ($valuation && $valuation['total'] !== null)
    <div {{ $attributes->merge(['class' => $compact ? 'text-xs' : 'mt-2 border-t border-base-200 pt-2 text-xs']) }}>
        <div class="font-semibold text-content-accent">
            {{ $label }}: {{ number_format($valuation['total'], 0, ',', '.') }} silver
            @if (isset($confidenceLabels[$valuation['confidence']]))
                <span class="font-normal text-content-light/60">· {{ $confidenceLabels[$valuation['confidence']] }}</span>
            @endif
        </div>
        @unless ($compact)
            <div class="text-content-light/60">
                {{ $basisLabels[$valuation['basis'] ?? ''] ?? 'Referencia de mercado' }}
                @if ($valuation['unpriced_items'] > 0)
                    · {{ $valuation['unpriced_items'] }} sin cotización
                @endif
            </div>
            <details class="mt-1">
                <summary class="cursor-pointer text-content-light/70">Detalle por pieza</summary>
                <ul class="mt-1 space-y-0.5">
                    @foreach ($valuation['items'] as $item)
                        <li>
                            {{ $item['count'] }} × {{ $item['item_type'] }} (calidad {{ $item['quality'] }})
                            —
                            @if ($item['line_total'] !== null)
                                {{ number_format($item['line_total'], 0, ',', '.') }} silver
                                @if ($item['source'] === 'black_market')
                                    <span class="text-content-light/60">(Black Market)</span>
                                @endif
                            @else
                                <span class="text-content-light/60">sin precio</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        @endunless
    </div>
@endif
