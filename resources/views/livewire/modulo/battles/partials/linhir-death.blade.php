@php($canRequest = $death['can_request'] ?? false)

<div wire:key="linhir-death-{{ $death['event_id'] }}" class="rounded-lg border border-base-300 bg-base-300 p-3">
    <div class="flex flex-wrap items-center gap-2 text-xs text-content-light/70">
        <span class="font-semibold text-content-light">Muerte #{{ $death['event_id'] }}</span>
        <span>{{ $death['timestamp_label'] ?? 'Fecha no disponible' }}</span>
        @if($death['battle_id'])
            <a href="{{ route('battles.show', $death['battle_id']) }}" class="text-primary hover:underline">
                Batalla #{{ $death['battle_id'] }}
            </a>
        @endif
        @if($death['kill_area'])
            <span>· {{ $death['kill_area'] }}</span>
        @endif
    </div>

    <div class="mt-2 flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @forelse($death['items'] as $data)
                <div class="relative group">
                    <div class="w-12 h-12 bg-base-200 rounded border border-base-300 flex items-center justify-center p-1">
                        @if($data['image'])
                            <img src="{{ $data['image'] }}" alt="{{ $data['name'] }}" class="w-full h-full object-contain">
                        @else
                            <span class="text-[10px] text-center leading-tight">{{ $data['name'] }}</span>
                        @endif
                    </div>

                    @if($data['count'] > 1)
                        <span class="absolute -top-1 -right-1 bg-primary text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full shadow">
                            x{{ $data['count'] }}
                        </span>
                    @endif

                    <div class="absolute bottom-full left-1/2 -translate-x-1/2 mb-1 hidden group-hover:block z-10">
                        <div class="bg-base-100 text-content-light text-xs px-2 py-1 rounded shadow-lg whitespace-nowrap border border-base-300">
                            {{ $data['label'] ? $data['label'].' ' : '' }}{{ $data['name'] }}
                        </div>
                    </div>
                </div>
            @empty
                <span class="text-xs text-content-light/60">Sin equipo registrado.</span>
            @endforelse
        </div>

        <div class="shrink-0 text-right">
            @if($death['request_status'])
                <span @class([
                    'inline-flex rounded-full px-2 py-1 text-xs font-semibold',
                    'bg-warning/20 text-warning' => $death['request_status'] === 'pending',
                    'bg-info/20 text-info' => $death['request_status'] === 'approved',
                    'bg-error/20 text-error' => $death['request_status'] === 'rejected',
                    'bg-success/20 text-success' => $death['request_status'] === 'delivered',
                ])>
                    {{ match ($death['request_status']) {
                        'pending' => 'Pendiente',
                        'approved' => 'Aprobada',
                        'rejected' => 'Rechazada',
                        'delivered' => 'Entregada',
                        default => $death['request_status'],
                    } }}
                </span>
            @elseif(! ($death['has_equipment'] ?? true))
                <span class="text-xs text-content-light/60">Sin equipo para reequipar</span>
            @elseif(! $death['is_linked'])
                <span class="text-xs text-content-light/60">Sin Discord vinculado</span>
            @elseif(! $canRequest)
                <span class="text-xs text-content-light/60">Solo el miembro u oficial</span>
            @else
                <button wire:click="requestReequipment({{ $death['event_id'] }})"
                    wire:loading.attr="disabled" wire:target="requestReequipment"
                    class="rounded-md bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50">
                    Solicitud de reequipos
                </button>
            @endif
        </div>
    </div>

    @if (! empty($death['valuation']['total']))
        <x-market-valuation :valuation="$death['valuation']" :label="'Valor estimado del set'" compact class="mt-2" />
    @endif
</div>
