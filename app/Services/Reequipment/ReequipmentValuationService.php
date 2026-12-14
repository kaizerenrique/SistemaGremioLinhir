<?php

namespace App\Services\Reequipment;

use App\Models\KillEvent;
use App\Services\Market\AlbionMarketPriceService;
use Illuminate\Support\Collection;

/**
 * Valora el equipo perdido en una muerte usando precios de referencia
 * del mercado como orientación para decidir el reequipo.
 */
class ReequipmentValuationService
{
    public const METHOD = 'market_reference';

    public function __construct(private AlbionMarketPriceService $market) {}

    /**
     * @param  iterable<KillEvent>  $events
     * @return array<int, array<string, mixed>> valuaciones indexadas por id de evento.
     */
    public function forEvents(iterable $events): array
    {
        $events = collect($events)
            ->filter(fn ($event) => $event instanceof KillEvent)
            ->unique('id')
            ->values();

        if ($events->isEmpty()) {
            return [];
        }

        $pairs = [];

        foreach ($events as $event) {
            foreach ($this->equipmentFor($event) as $equipment) {
                $pairs[] = [
                    'item_id' => $equipment->item_type,
                    'quality' => $equipment->quality,
                ];
            }
        }

        $prices = $this->market->referencePrices($pairs);

        $valuations = [];

        foreach ($events as $event) {
            $valuations[$event->id] = $this->buildValuation($event, $prices);
        }

        return $valuations;
    }

    /**
     * @return array<string, mixed>
     */
    public function forEvent(KillEvent $event): array
    {
        return $this->forEvents([$event])[$event->id] ?? $this->emptyValuation();
    }

    /**
     * @param  array<string, array<string, mixed>>  $prices
     * @return array<string, mixed>
     */
    private function buildValuation(KillEvent $event, array $prices): array
    {
        $items = [];
        $total = 0;
        $priced = 0;
        $unpriced = 0;
        $usedBlackMarket = false;
        $usedSingleCity = false;
        $usedCities = false;

        foreach ($this->equipmentFor($event) as $equipment) {
            $quality = max(1, (int) $equipment->quality);
            $quantity = max(1, (int) $equipment->count);
            $itemType = strtoupper(trim((string) $equipment->item_type));
            $price = $prices[$itemType.'|'.$quality] ?? null;
            $unitPrice = $price['unit_price'] ?? null;
            $lineTotal = $unitPrice !== null ? $unitPrice * $quantity : null;

            if ($lineTotal !== null) {
                $total += $lineTotal;
                $priced++;
            } else {
                $unpriced++;
            }

            if (($price['source'] ?? null) === 'black_market') {
                $usedBlackMarket = true;
            }

            if (($price['source'] ?? null) === 'cities') {
                $usedCities = true;

                if (($price['cities'] ?? 0) < 2) {
                    $usedSingleCity = true;
                }
            }

            $items[] = [
                'item_type' => $equipment->item_type,
                'quality' => $quality,
                'count' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'source' => $price['source'] ?? null,
                'cities' => $price['cities'] ?? 0,
            ];
        }

        return [
            'total' => $priced > 0 ? (int) $total : null,
            'currency' => 'silver',
            'method' => self::METHOD,
            'basis' => $this->basis($usedCities, $usedBlackMarket),
            'confidence' => $this->confidence($priced, $unpriced, $usedBlackMarket, $usedSingleCity),
            'priced_items' => $priced,
            'unpriced_items' => $unpriced,
            'items' => $items,
        ];
    }

    private function basis(bool $usedCities, bool $usedBlackMarket): ?string
    {
        if ($usedCities && $usedBlackMarket) {
            return 'mixed';
        }

        if ($usedCities) {
            return 'cities';
        }

        return $usedBlackMarket ? 'black_market' : null;
    }

    private function confidence(int $priced, int $unpriced, bool $usedBlackMarket, bool $usedSingleCity): ?string
    {
        if ($priced === 0) {
            return null;
        }

        if ($unpriced > 0 || $usedBlackMarket) {
            return 'baja';
        }

        return $usedSingleCity ? 'media' : 'alta';
    }

    /**
     * @return Collection<int, \App\Models\KillEventEquipment>
     */
    private function equipmentFor(KillEvent $event): Collection
    {
        return $event->relationLoaded('victimEquipment')
            ? $event->victimEquipment
            : $event->victimEquipment()->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyValuation(): array
    {
        return [
            'total' => null,
            'currency' => 'silver',
            'method' => self::METHOD,
            'basis' => null,
            'confidence' => null,
            'priced_items' => 0,
            'unpriced_items' => 0,
            'items' => [],
        ];
    }
}
