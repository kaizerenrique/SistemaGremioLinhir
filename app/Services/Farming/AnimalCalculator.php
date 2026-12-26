<?php

namespace App\Services\Farming;

class AnimalCalculator
{
    public const SALE_ORDER = 'orden';

    public const SALE_DIRECT = 'directa';

    public const MODEL_BREEDING = 'breeding';

    public const MODEL_BUTCHER = 'butcher';

    public const MODEL_PRODUCT = 'product';

    /**
     * Calcula el profit diario de cada animal en los tres modelos de la hoja
     * de cálculo: criar y vender adultos, descuartizar y ordeñar/recolectar.
     *
     * @param  array<string, array<string, numeric>>  $prices
     * @param  array{plots?: int, premium?: bool, focus?: bool, city_bonus?: bool, sale_mode?: string, station_fee?: numeric}  $options
     * @return array<string, array<string, mixed>>
     */
    public function calculate(array $prices, array $options = []): array
    {
        $plots = $this->clampPlots((int) ($options['plots'] ?? 1));
        $premium = (bool) ($options['premium'] ?? false);
        $focus = (bool) ($options['focus'] ?? false);
        $cityBonus = (bool) ($options['city_bonus'] ?? false);
        $saleMode = $this->normalizeSaleMode((string) ($options['sale_mode'] ?? self::SALE_ORDER));
        $stationFee = max(0.0, (float) ($options['station_fee'] ?? 0));

        $animals = $this->slotsFor($plots);
        $foodUnits = $this->foodUnitsFor($plots);
        $meatUnits = $this->meatUnitsFor($plots, $cityBonus);
        $productUnits = $this->productUnitsFor($plots, $cityBonus);
        $stationCost = $this->stationFeeFor($plots, $stationFee);
        $taxRate = $this->taxRate($premium, $saleMode);
        $names = $this->itemNames();

        $results = [];

        foreach ($this->animals() as $key => $animal) {
            $babyPrice = $this->price($prices, $key, 'baby');
            $grownPrice = $this->price($prices, $key, 'grown');
            $foodPrice = $this->price($prices, $key, 'food');
            $meatPrice = $this->price($prices, $key, 'meat');
            $productPrice = $this->price($prices, $key, 'product');

            $offspringRate = (float) ($focus ? $animal['focus_offspring'] : $animal['offspring']);
            $newBabies = $animals * $offspringRate / 100;

            $babyCost = $animals * $babyPrice;
            $foodCost = $foodUnits * $foodPrice;
            $offspringValue = $newBabies * $babyPrice;

            // Modelo 1: comprar crías, criar y vender los adultos.
            $adultRevenue = $animals * $grownPrice * (1 - $taxRate);
            $breedingProfit = $adultRevenue + $offspringValue - $babyCost - $foodCost;

            // Modelo 2: criar y descuartizar el adulto para vender la carne.
            $meatRevenue = $meatUnits * $meatPrice * (1 - $taxRate);
            $butcherProfit = $meatRevenue - $babyCost - $foodCost + $offspringValue - $stationCost;

            $results[$key] = [
                'key' => $key,
                'name' => (string) $animal['name'],
                'tier' => (int) $animal['tier'],
                'label' => 'T'.$animal['tier'],
                'offspring' => $offspringRate,
                'new_babies' => $newBabies,
                'food_units' => $foodUnits,
                'items' => [
                    'baby' => $this->item($names, $animal['baby'] ?? null, $babyPrice),
                    'grown' => $this->item($names, $animal['grown'] ?? null, $grownPrice),
                    'food' => $this->item($names, $animal['food'] ?? null, $foodPrice),
                    'meat' => $this->item($names, $animal['meat'] ?? null, $meatPrice),
                    'product' => $this->item($names, $animal['product'] ?? null, $productPrice),
                ],
                self::MODEL_BREEDING => [
                    'animals' => $animals,
                    'adult_revenue' => $adultRevenue,
                    'offspring_value' => $offspringValue,
                    'baby_cost' => $babyCost,
                    'food_cost' => $foodCost,
                    'profit' => $breedingProfit,
                ],
                self::MODEL_BUTCHER => [
                    'units' => $meatUnits,
                    'revenue' => $meatRevenue,
                    'baby_cost' => $babyCost,
                    'food_cost' => $foodCost,
                    'offspring_value' => $offspringValue,
                    'station_fee' => $stationCost,
                    'profit' => $butcherProfit,
                ],
                self::MODEL_PRODUCT => ($animal['product'] ?? null) === null ? null : [
                    'units' => $productUnits,
                    'revenue' => $productUnits * $productPrice * (1 - $taxRate),
                    'food_cost' => $foodCost,
                    'profit' => $productUnits * $productPrice * (1 - $taxRate) - $foodCost,
                ],
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     * @return array<string, int> suma del profit diario de cada modelo
     */
    public function summarize(array $results): array
    {
        $summary = [
            self::MODEL_BREEDING => 0.0,
            self::MODEL_BUTCHER => 0.0,
            self::MODEL_PRODUCT => 0.0,
        ];

        foreach ($results as $result) {
            $summary[self::MODEL_BREEDING] += (float) $result[self::MODEL_BREEDING]['profit'];
            $summary[self::MODEL_BUTCHER] += (float) $result[self::MODEL_BUTCHER]['profit'];
            $summary[self::MODEL_PRODUCT] += (float) ($result[self::MODEL_PRODUCT]['profit'] ?? 0.0);
        }

        return array_map(fn (float $value) => (int) round($value), $summary);
    }

    public function clampPlots(int $plots): int
    {
        $min = (int) config('crianza.plots.min', 1);
        $max = (int) config('crianza.plots.max', 16);

        return max($min, min($plots, $max));
    }

    public function slotsFor(int $plots): int
    {
        return $this->clampPlots($plots) * (int) config('crianza.slots_per_plot', 9);
    }

    public function foodUnitsFor(int $plots): float
    {
        return (float) ($this->slotsFor($plots) * (int) config('crianza.food_per_animal', 9));
    }

    public function meatUnitsFor(int $plots, bool $cityBonus): float
    {
        $multiplier = (float) ($cityBonus
            ? config('crianza.meat.city_multiplier', 1.218)
            : config('crianza.meat.multiplier', 1.152));

        return $this->slotsFor($plots) * (float) config('crianza.meat.base', 18) * $multiplier;
    }

    public function productUnitsFor(int $plots, bool $cityBonus): float
    {
        $units = (float) ($cityBonus
            ? config('crianza.product.city_bonus', 20)
            : config('crianza.product.base', 18));

        return $this->slotsFor($plots) * $units;
    }

    /**
     * Tarifa de estación de todos los animales, en plata.
     */
    public function stationFeeFor(int $plots, float $stationFee): float
    {
        return $this->slotsFor($plots) * (float) config('crianza.station_fee_unit', 81) * $stationFee / 100;
    }

    public function taxRate(bool $premium, string $saleMode = self::SALE_ORDER): float
    {
        $base = (float) ($premium
            ? config('crianza.tax.premium', 0.04)
            : config('crianza.tax.standard', 0.08));

        $fee = $this->normalizeSaleMode($saleMode) === self::SALE_ORDER
            ? (float) config('crianza.tax.sell_order', 0.025)
            : 0.0;

        return $base + $fee;
    }

    public function normalizeSaleMode(string $saleMode): string
    {
        return $saleMode === self::SALE_DIRECT ? self::SALE_DIRECT : self::SALE_ORDER;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function animals(): array
    {
        return (array) config('crianza.animals', []);
    }

    /**
     * Campos de precio que usa cada animal en la calculadora.
     *
     * @return array<int, string>
     */
    public function priceFields(): array
    {
        return ['baby', 'grown', 'food', 'meat', 'product'];
    }

    /**
     * @return array<string, string> item_id => nombre
     */
    public function itemNames(): array
    {
        $names = (array) config('crianza.items', []);

        foreach ((array) config('cooking.ingredients', []) as $itemId => $ingredient) {
            $names[$itemId] ??= (string) ($ingredient['name'] ?? $itemId);
        }

        return $names;
    }

    /**
     * @param  array<string, string>  $names
     * @return array{id: string|null, name: string, price: float}
     */
    private function item(array $names, ?string $itemId, float $price): array
    {
        return [
            'id' => $itemId,
            'name' => $itemId === null ? '' : ($names[$itemId] ?? $itemId),
            'price' => $price,
        ];
    }

    /**
     * @param  array<string, array<string, numeric>>  $prices
     */
    private function price(array $prices, string $key, string $field): float
    {
        return max(0.0, (float) ($prices[$key][$field] ?? 0));
    }
}
