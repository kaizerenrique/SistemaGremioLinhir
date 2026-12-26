<?php

namespace App\Services\Cooking;

class CookingCalculator
{
    public const SALE_ORDER = 'orden';

    public const SALE_DIRECT = 'directa';

    /**
     * @return array<string, array<string, mixed>>
     */
    public function recipes(): array
    {
        return (array) config('cooking.recipes', []);
    }

    /**
     * @return array<string, array{name: string, group: string}>
     */
    public function ingredients(): array
    {
        return (array) config('cooking.ingredients', []);
    }

    /**
     * @return array<string, string>
     */
    public function specialties(): array
    {
        return (array) config('cooking.specialties', []);
    }

    /**
     * @return array<string, int>
     */
    public function defaultLevels(): array
    {
        return array_fill_keys(array_keys($this->specialties()), 1);
    }

    public function clampCrafts(int $crafts): int
    {
        $min = (int) config('cooking.crafts.min', 1);
        $max = (int) config('cooking.crafts.max', 5000);

        return max($min, min($crafts, $max));
    }

    public function clampLevel(mixed $level): int
    {
        return max(1, min(100, (int) $level));
    }

    public function normalizeSaleMode(string $saleMode): string
    {
        return $saleMode === self::SALE_DIRECT ? self::SALE_DIRECT : self::SALE_ORDER;
    }

    /**
     * Retorno de recursos: 1 - 1 / (1 + bonos).
     */
    public function rrrRate(bool $cityBonus, bool $useFocus): float
    {
        $bonus = (float) config('cooking.rrr.base', 0.18)
            + ($cityBonus ? (float) config('cooking.rrr.city', 0.15) : 0.0)
            + ($useFocus ? (float) config('cooking.rrr.focus', 0.59) : 0.0);

        return 1 - 1 / (1 + $bonus);
    }

    public function taxRate(bool $premium, string $saleMode = self::SALE_ORDER): float
    {
        $base = (float) ($premium
            ? config('cooking.tax.premium', 0.04)
            : config('cooking.tax.standard', 0.08));

        $fee = $this->normalizeSaleMode($saleMode) === self::SALE_ORDER
            ? (float) config('cooking.tax.sell_order', 0.025)
            : 0.0;

        return $base + $fee;
    }

    /**
     * Multiplicador de foco: 0.5 ^ ((2.8 * especialidad + 0.3 * resto) / 100).
     *
     * @param  array<string, mixed>  $levels
     */
    public function focusFactor(array $levels, string $specialty): float
    {
        $main = $this->clampLevel($levels[$specialty] ?? 1);
        $others = 0;

        foreach (array_keys($this->specialties()) as $key) {
            if ($key !== $specialty) {
                $others += $this->clampLevel($levels[$key] ?? 1);
            }
        }

        $mainWeight = (float) config('cooking.focus_weights.main', 2.8);
        $otherWeight = (float) config('cooking.focus_weights.other', 0.3);

        return 0.5 ** (($mainWeight * $main + $otherWeight * $others) / 100);
    }

    /**
     * Comisión de estación por lote elaborado.
     *
     * @param  array<string, mixed>  $recipe
     */
    public function stationFee(array $recipe, float $stationFeePer100): float
    {
        $nutrition = (float) config('cooking.nutrition_per_item_value', 0.1125) * (int) ($recipe['item_value'] ?? 0);
        $units = max(1, (int) ($recipe['output'] ?? 10));

        return $nutrition * $stationFeePer100 / 100 * $units;
    }

    /**
     * @param  array<string, mixed>  $prices  [ingrediente|receta => precio unitario]
     * @param  array{crafts?: int, premium?: bool, focus?: bool, city_bonus?: bool, station_fee?: float, levels?: array<string, mixed>, sale_mode?: string}  $options
     * @return array<string, mixed>
     */
    public function calculate(string $recipeKey, array $prices, array $options = []): array
    {
        $recipe = $this->recipes()[$recipeKey] ?? null;

        if ($recipe === null) {
            return [];
        }

        $crafts = $this->clampCrafts((int) ($options['crafts'] ?? 1));
        $premium = (bool) ($options['premium'] ?? false);
        $useFocus = (bool) ($options['focus'] ?? false);
        $cityBonus = (bool) ($options['city_bonus'] ?? false);
        $saleMode = $this->normalizeSaleMode((string) ($options['sale_mode'] ?? self::SALE_ORDER));
        $stationFeePer100 = max(0.0, (float) ($options['station_fee'] ?? config('cooking.station_fee', 340)));
        $levels = (array) ($options['levels'] ?? $this->defaultLevels());
        $specialty = (string) $recipe['specialty'];

        $units = max(1, (int) ($recipe['output'] ?? 10));
        $output = $units * $crafts;

        $rrr = $this->rrrRate($cityBonus, $useFocus);
        $tax = $this->taxRate($premium, $saleMode);
        $focusFactor = $this->focusFactor($levels, $specialty);
        $focusPerCraft = (float) $recipe['focus'] * $focusFactor;
        $stationFee = $this->stationFee($recipe, $stationFeePer100);

        $ingredientRows = [];
        $ingredientsCost = 0.0;

        foreach ((array) $recipe['ingredients'] as $ingredientKey => $quantity) {
            $unitPrice = max(0.0, (float) ($prices[$ingredientKey] ?? 0));
            $rowTotal = $unitPrice * (int) $quantity;
            $ingredientsCost += $rowTotal;

            $ingredientRows[] = [
                'key' => $ingredientKey,
                'name' => (string) ($this->ingredients()[$ingredientKey]['name'] ?? $ingredientKey),
                'group' => (string) ($this->ingredients()[$ingredientKey]['group'] ?? 'misc'),
                'quantity' => (int) $quantity,
                'unit_price' => $unitPrice,
                'row_total' => $rowTotal,
            ];
        }

        $materialCost = $ingredientsCost * (1 - $rrr);
        $batchCost = $materialCost + $stationFee;
        $unitCost = $batchCost / $units;

        $salePrice = max(0.0, (float) ($prices[$recipeKey] ?? 0));
        $unitProfit = $salePrice - $salePrice * $tax - $unitCost;
        $batchProfit = $unitProfit * $units;

        return [
            'key' => $recipeKey,
            'name' => (string) $recipe['name'],
            'label' => $this->label($recipeKey),
            'specialty' => $specialty,
            'specialty_label' => (string) ($this->specialties()[$specialty] ?? $specialty),
            'tier' => (int) $recipe['tier'],
            'enchantment' => (int) $recipe['enchantment'],
            'units' => $units,
            'crafts' => $crafts,
            'output' => $output,
            'focus' => (float) $recipe['focus'],
            'focus_factor' => $focusFactor,
            'focus_per_craft' => $focusPerCraft,
            'total_focus' => $focusPerCraft * $crafts,
            'fame' => (int) $recipe['fame'],
            'item_value' => (int) $recipe['item_value'],
            'rrr' => $rrr,
            'tax' => $tax,
            'station_fee' => $stationFee,
            'ingredients_cost' => $ingredientsCost,
            'material_cost' => $materialCost,
            'batch_cost' => $batchCost,
            'unit_cost' => $unitCost,
            'investment' => $batchCost * $crafts,
            'sale_price' => $salePrice,
            'unit_profit' => $unitProfit,
            'batch_profit' => $batchProfit,
            'total_profit' => $batchProfit * $crafts,
            'silver_per_focus' => $focusPerCraft > 0 ? $batchProfit / $focusPerCraft : null,
            'ingredient_rows' => $ingredientRows,
        ];
    }

    /**
     * Claves de la receta base y sus variantes de encantamiento (@1..@3).
     *
     * @return array<int, string>
     */
    public function familyKeys(string $recipeKey): array
    {
        $base = explode('@', $recipeKey)[0];

        return array_values(array_filter(
            array_keys($this->recipes()),
            fn (string $key) => explode('@', $key)[0] === $base
        ));
    }

    /**
     * @param  array<string, mixed>  $prices
     * @param  array<string, mixed>  $options
     * @return array<string, array<string, mixed>>
     */
    public function family(string $recipeKey, array $prices, array $options = []): array
    {
        $results = [];

        foreach ($this->familyKeys($recipeKey) as $key) {
            $results[$key] = $this->calculate($key, $prices, $options);
        }

        return $results;
    }

    /**
     * Ítems que hay que consultar en el mercado para una receta y sus variantes.
     *
     * @return array<int, string>
     */
    public function marketItemIds(string $recipeKey): array
    {
        $keys = $this->familyKeys($recipeKey);
        $ingredients = [];

        foreach ($keys as $key) {
            foreach (array_keys((array) ($this->recipes()[$key]['ingredients'] ?? [])) as $ingredientKey) {
                $ingredients[$ingredientKey] = true;
            }
        }

        return array_merge(array_keys($ingredients), $keys);
    }

    /**
     * @param  array<string, array<string, mixed>>  $results
     * @return array{rows: array<int, array<string, mixed>>, materials: float, station_fees: float, total: float}
     */
    public function shoppingList(array $results): array
    {
        $rows = [];

        foreach ($results as $result) {
            $keepers = 1 - (float) $result['rrr'];

            foreach ($result['ingredient_rows'] as $row) {
                $key = $row['key'];

                $rows[$key] ??= [
                    'key' => $key,
                    'name' => $row['name'],
                    'group' => $row['group'],
                    'unit_price' => $row['unit_price'],
                    'quantity' => 0.0,
                ];

                $rows[$key]['quantity'] += $row['quantity'] * (int) $result['crafts'] * $keepers;
            }
        }

        $materials = 0.0;
        $stationFees = 0.0;

        foreach ($rows as &$row) {
            $row['total'] = $row['quantity'] * $row['unit_price'];
            $materials += $row['total'];
        }

        unset($row);

        foreach ($results as $result) {
            $stationFees += (float) $result['station_fee'] * (int) $result['crafts'];
        }

        return [
            'rows' => array_values($rows),
            'materials' => $materials,
            'station_fees' => $stationFees,
            'total' => $materials + $stationFees,
        ];
    }

    /**
     * Fama acumulada: índice = nivel de maestría, valor = fama para alcanzarlo.
     *
     * @return array<int, int>
     */
    public function cumulativeFame(): array
    {
        $perLevel = (array) config('cooking.mastery', []);
        $cumulative = [];
        $total = 0;

        for ($level = 1; $level <= count($perLevel); $level++) {
            $total += (int) ($perLevel[$level] ?? 0);
            $cumulative[$level] = $total;
        }

        return $cumulative;
    }

    /**
     * Crafteos y plata necesarios para llevar la maestría de la receta al nivel objetivo.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public function masteryStudy(array $result, int $currentLevel, float $currentFame = 0.0, int $targetLevel = 100): array
    {
        $cumulative = $this->cumulativeFame();
        $targetLevel = max(1, min($targetLevel, count($cumulative)));
        $currentLevel = max(1, min($currentLevel, $targetLevel));

        $remaining = max(
            0.0,
            (float) ($cumulative[$targetLevel] ?? 0) - (float) ($cumulative[$currentLevel] ?? 0) - $currentFame
        );

        $famePerCraft = (int) $result['fame'];
        $craftsNeeded = $famePerCraft > 0 ? (int) ceil($remaining / $famePerCraft) : 0;
        $batchCost = (float) $result['batch_cost'];

        return [
            'current_level' => $currentLevel,
            'target_level' => $targetLevel,
            'current_fame' => $currentFame,
            'remaining_fame' => $remaining,
            'fame_per_craft' => $famePerCraft,
            'crafts_needed' => $craftsNeeded,
            'silver_needed' => $craftsNeeded * $batchCost,
            'silver_per_fame' => $famePerCraft > 0 ? $batchCost / $famePerCraft : null,
            'focus_needed' => $craftsNeeded * (float) $result['focus_per_craft'],
        ];
    }

    /**
     * Recetas ordenadas por plata invertida por punto de fama.
     *
     * @param  array<string, mixed>  $prices
     * @param  array<string, mixed>  $options
     * @return array<int, array<string, mixed>>
     */
    public function powerLevel(array $prices, array $options = []): array
    {
        $rows = [];

        foreach (array_keys($this->recipes()) as $key) {
            $result = $this->calculate($key, $prices, $options);

            if ($result === [] || (int) $result['fame'] <= 0) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'label' => $result['label'],
                'specialty' => $result['specialty'],
                'specialty_label' => $result['specialty_label'],
                'tier' => $result['tier'],
                'fame' => $result['fame'],
                'batch_cost' => $result['batch_cost'],
                'silver_per_fame' => $result['batch_cost'] / $result['fame'],
            ];
        }

        usort($rows, fn (array $a, array $b) => $a['silver_per_fame'] <=> $b['silver_per_fame']);

        return $rows;
    }

    public function label(string $recipeKey): string
    {
        $recipe = $this->recipes()[$recipeKey] ?? null;

        if ($recipe === null) {
            return $recipeKey;
        }

        $enchantment = (int) ($recipe['enchantment'] ?? 0);

        return $recipe['name'].($enchantment > 0 ? ' .'.$enchantment : '');
    }
}
