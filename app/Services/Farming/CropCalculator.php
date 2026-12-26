<?php

namespace App\Services\Farming;

class CropCalculator
{
    public const SALE_ORDER = 'orden';

    public const SALE_DIRECT = 'directa';

    /**
     * Calcula el resultado esperado de una cosecha por cultivo.
     *
     * @param  array<string, array{seed: numeric, product: numeric}>  $prices
     * @param  array{plots?: int, premium?: bool, focus?: bool, city?: string, sale_mode?: string}  $options
     * @return array<string, array<string, mixed>>
     */
    public function calculate(array $prices, array $options = []): array
    {
        $plots = $this->clampPlots((int) ($options['plots'] ?? 1));
        $premium = (bool) ($options['premium'] ?? false);
        $focus = (bool) ($options['focus'] ?? false);
        $city = trim((string) ($options['city'] ?? ''));
        $saleMode = $this->normalizeSaleMode((string) ($options['sale_mode'] ?? self::SALE_ORDER));

        $spots = $this->spotsFor($plots);
        $baseYieldPerSpot = $this->baseYieldPerSpot($premium);
        $taxRate = $this->taxRate($premium, $saleMode);
        $cityBonus = (float) config('farming.yield.city_bonus', 0.10);

        $results = [];

        foreach ($this->crops() as $key => $crop) {
            $seedPrice = max(0.0, (float) ($prices[$key]['seed'] ?? 0));
            $productPrice = max(0.0, (float) ($prices[$key]['product'] ?? 0));

            $hasCityBonus = $city !== '' && strcasecmp($city, (string) $crop['bonus_city']) === 0;
            $yieldPerSpot = $baseYieldPerSpot * ($hasCityBonus ? 1 + $cityBonus : 1.0);
            $totalYield = $spots * $yieldPerSpot;

            $seedReturn = (float) ($focus ? $crop['focus_seed_return'] : $crop['seed_return']);
            $seedsReturned = $spots * $seedReturn / 100;
            $seedsToBuy = max(0.0, $spots - $seedsReturned);
            $surplusSeeds = max(0.0, $seedsReturned - $spots);

            $cropRevenue = $totalYield * $productPrice;
            $surplusSeedRevenue = $surplusSeeds * $seedPrice;
            $grossRevenue = $cropRevenue + $surplusSeedRevenue;
            $marketTax = $grossRevenue * $taxRate;
            $seedCost = $seedsToBuy * $seedPrice;
            $profit = $grossRevenue - $marketTax - $seedCost;

            $results[$key] = [
                'key' => $key,
                'name' => $crop['name'],
                'tier' => $crop['tier'],
                'group' => $crop['group'],
                'bonus_city' => $crop['bonus_city'],
                'has_city_bonus' => $hasCityBonus,
                'seed_image' => $crop['seed_image'],
                'product_image' => $crop['product_image'],
                'seed_return' => $seedReturn,
                'seeds_returned' => $seedsReturned,
                'seeds_to_buy' => $seedsToBuy,
                'surplus_seeds' => $surplusSeeds,
                'yield' => $totalYield,
                'crop_revenue' => $cropRevenue,
                'surplus_seed_revenue' => $surplusSeedRevenue,
                'gross_revenue' => $grossRevenue,
                'market_tax' => $marketTax,
                'seed_cost' => $seedCost,
                'profit' => (int) round($profit),
                'profit_raw' => $profit,
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     * @param  array{premium?: bool, sale_mode?: string}  $options
     * @return array{total_profit: int, profit_per_day: int, growth_hours: int, tax_rate: float}
     */
    public function summarize(array $results, array $options = []): array
    {
        $premium = (bool) ($options['premium'] ?? false);
        $saleMode = $this->normalizeSaleMode((string) ($options['sale_mode'] ?? self::SALE_ORDER));
        $growthHours = $this->growthHours($premium);
        $totalProfit = array_sum(array_column($results, 'profit_raw'));

        return [
            'total_profit' => (int) round($totalProfit),
            'profit_per_day' => $growthHours > 0 ? (int) round($totalProfit * 24 / $growthHours) : 0,
            'growth_hours' => $growthHours,
            'tax_rate' => $this->taxRate($premium, $saleMode),
        ];
    }

    public function clampPlots(int $plots): int
    {
        $min = (int) config('farming.plots.min', 1);
        $max = (int) config('farming.plots.max', 16);

        return max($min, min($plots, $max));
    }

    public function spotsFor(int $plots): int
    {
        return $this->clampPlots($plots) * (int) config('farming.spots_per_plot', 9);
    }

    public function baseYieldPerSpot(bool $premium): float
    {
        return (float) ($premium
            ? config('farming.yield.premium', 9.0)
            : config('farming.yield.standard', 4.5));
    }

    public function taxRate(bool $premium, string $saleMode = self::SALE_ORDER): float
    {
        $base = (float) ($premium
            ? config('farming.tax.premium', 0.04)
            : config('farming.tax.standard', 0.08));

        $fee = $this->normalizeSaleMode($saleMode) === self::SALE_ORDER
            ? (float) config('farming.tax.sell_order', 0.025)
            : 0.0;

        return $base + $fee;
    }

    public function growthHours(bool $premium): int
    {
        return (int) ($premium
            ? config('farming.growth_hours.premium', 22)
            : config('farming.growth_hours.standard', 44));
    }

    public function normalizeSaleMode(string $saleMode): string
    {
        return $saleMode === self::SALE_DIRECT ? self::SALE_DIRECT : self::SALE_ORDER;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function crops(): array
    {
        return (array) config('farming.crops', []);
    }

    /**
     * @return array<int, string>
     */
    public function cities(): array
    {
        return (array) config('farming.cities', []);
    }
}
