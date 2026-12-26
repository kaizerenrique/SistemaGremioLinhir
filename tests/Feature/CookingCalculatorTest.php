<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Calculadoras\Calculadoradecocina;
use App\Services\Cooking\CookingCalculator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CookingCalculatorTest extends TestCase
{
    private function calculator(): CookingCalculator
    {
        return app(CookingCalculator::class);
    }

    public function test_calculates_unit_cost_and_profit_for_a_t7_omelette(): void
    {
        $result = $this->calculator()->calculate('T7_MEAL_OMELETTE', [
            'T7_CORN' => 10,
            'T5_EGG' => 20,
            'T7_MEAT' => 30,
            'T7_MEAL_OMELETTE' => 1000,
        ], ['crafts' => 2]);

        $this->assertEqualsWithDelta(2880.0, $result['ingredients_cost'], 0.001);
        $this->assertEqualsWithDelta(1927.8, $result['station_fee'], 0.001);
        $this->assertEqualsWithDelta(2440.677966, $result['material_cost'], 0.001);
        $this->assertEqualsWithDelta(4368.477966, $result['batch_cost'], 0.001);
        $this->assertEqualsWithDelta(436.8477966, $result['unit_cost'], 0.001);
        $this->assertEqualsWithDelta(0.105, $result['tax'], 0.0001);
        $this->assertEqualsWithDelta(458.1522034, $result['unit_profit'], 0.001);
        $this->assertEqualsWithDelta(9163.044068, $result['total_profit'], 0.001);
        $this->assertSame(20, $result['output']);
    }

    public function test_resource_return_and_tax_follow_game_bonuses(): void
    {
        $calculator = $this->calculator();

        $this->assertEqualsWithDelta(0.1525423729, $calculator->rrrRate(false, false), 0.0000001);
        $this->assertEqualsWithDelta(0.2481203008, $calculator->rrrRate(true, false), 0.0000001);
        $this->assertEqualsWithDelta(0.4791666667, $calculator->rrrRate(true, true), 0.0000001);

        $this->assertEqualsWithDelta(0.105, $calculator->taxRate(false), 0.0001);
        $this->assertEqualsWithDelta(0.065, $calculator->taxRate(true), 0.0001);
        $this->assertEqualsWithDelta(0.08, $calculator->taxRate(false, CookingCalculator::SALE_DIRECT), 0.0001);
        $this->assertEqualsWithDelta(0.04, $calculator->taxRate(true, CookingCalculator::SALE_DIRECT), 0.0001);
    }

    public function test_focus_factor_grows_with_specialty_mastery(): void
    {
        $calculator = $this->calculator();
        $levels = $calculator->defaultLevels();

        $this->assertEqualsWithDelta(0.9625944431, $calculator->focusFactor($levels, 'omelette'), 0.0000001);

        $levels['omelette'] = 100;

        $this->assertEqualsWithDelta(0.5 ** ((2.8 * 100 + 0.3 * 9) / 100), $calculator->focusFactor($levels, 'omelette'), 0.0000001);
        $this->assertEqualsWithDelta(0.5 ** ((2.8 * 1 + 0.3 * 108) / 100), $calculator->focusFactor($levels, 'soup'), 0.0000001);
    }

    public function test_silver_per_focus_uses_batch_profit_and_focus_per_craft(): void
    {
        $result = $this->calculator()->calculate('T7_MEAL_OMELETTE', [
            'T7_CORN' => 10,
            'T5_EGG' => 20,
            'T7_MEAT' => 30,
            'T7_MEAL_OMELETTE' => 1000,
        ]);

        $this->assertEqualsWithDelta(4640 * 0.9625944431, $result['focus_per_craft'], 0.001);
        $this->assertEqualsWithDelta(4466.4382156, $result['focus_per_craft'], 0.001);
        $this->assertEqualsWithDelta(4581.522034 / 4466.4382156, $result['silver_per_focus'], 0.0001);
    }

    public function test_shopping_list_discounts_quantities_by_resource_return(): void
    {
        $calculator = $this->calculator();
        $result = $calculator->calculate('T7_MEAL_OMELETTE', [
            'T7_CORN' => 10,
            'T5_EGG' => 20,
            'T7_MEAT' => 30,
        ], ['crafts' => 1, 'city_bonus' => true]);

        $list = $calculator->shoppingList([$result]);
        $rows = collect($list['rows'])->keyBy('key');

        $keepers = 1 - 0.2481203008;

        $this->assertEqualsWithDelta(36 * $keepers, $rows['T7_CORN']['quantity'], 0.001);
        $this->assertEqualsWithDelta(72 * $keepers, $rows['T7_MEAT']['quantity'], 0.001);
        $this->assertEqualsWithDelta(36 * $keepers * 10, $rows['T7_CORN']['total'], 0.001);
        $this->assertEqualsWithDelta(1927.8, $list['station_fees'], 0.001);
        $this->assertEqualsWithDelta($list['materials'] + 1927.8, $list['total'], 0.001);
    }

    public function test_enchanted_variants_add_fish_sauce_and_extra_focus(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(
            ['T7_MEAL_OMELETTE', 'T7_MEAL_OMELETTE@1', 'T7_MEAL_OMELETTE@2', 'T7_MEAL_OMELETTE@3'],
            $calculator->familyKeys('T7_MEAL_OMELETTE')
        );

        $variant = $calculator->calculate('T7_MEAL_OMELETTE@2', ['T1_FISHSAUCE_LEVEL2' => 500]);
        $ingredients = collect($variant['ingredient_rows'])->keyBy('key');

        $this->assertSame(90, $ingredients['T1_FISHSAUCE_LEVEL2']['quantity']);
        $this->assertEqualsWithDelta(10650 * 0.9625944431, $variant['focus_per_craft'], 0.001);
        $this->assertSame('Tortilla de cerdo .2', $variant['label']);
    }

    public function test_mastery_study_uses_the_fame_table(): void
    {
        $calculator = $this->calculator();
        $result = $calculator->calculate('T7_MEAL_OMELETTE', [
            'T7_CORN' => 10,
            'T5_EGG' => 20,
            'T7_MEAT' => 30,
        ]);

        $this->assertSame(4035884, $calculator->cumulativeFame()[100]);

        $study = $calculator->masteryStudy($result, 1, 0.0);

        $this->assertEqualsWithDelta(4032320.0, $study['remaining_fame'], 0.001);
        $this->assertSame(1067, $study['crafts_needed']);
        $this->assertEqualsWithDelta(1067 * $result['batch_cost'], $study['silver_needed'], 0.001);
        $this->assertEqualsWithDelta($result['batch_cost'] / 3780, $study['silver_per_fame'], 0.0001);

        $done = $calculator->masteryStudy($result, 100, 0.0);
        $this->assertSame(0, $done['crafts_needed']);
    }

    public function test_power_level_ranks_recipes_by_silver_per_fame(): void
    {
        $ranking = $this->calculator()->powerLevel([
            'T1_CARROT' => 100,
            'T2_BEAN' => 100,
            'T7_CORN' => 10,
            'T5_EGG' => 20,
            'T7_MEAT' => 30,
        ]);

        $this->assertNotEmpty($ranking);

        $values = array_column($ranking, 'silver_per_fame');
        $sorted = $values;
        sort($sorted);

        $this->assertSame($sorted, $values);
    }

    public function test_public_calculator_page_renders(): void
    {
        $this->get('/calculadora-de-cocina')
            ->assertOk()
            ->assertSee('Calculadora de Cocina');
    }

    public function test_recipe_selector_binds_the_recipe_key_as_option_value(): void
    {
        $html = Livewire::test(Calculadoradecocina::class)->html();

        $this->assertStringContainsString('value="T7_MEAL_OMELETTE"', $html);
        $this->assertStringContainsString('value="T1_MEAL_SOUP"', $html);
        $this->assertStringNotContainsString('<option value="0"', $html);
        $this->assertStringContainsString('wire:model.live="receta"', $html);
    }

    public function test_unknown_recipe_falls_back_instead_of_emptying_the_view(): void
    {
        Livewire::test(Calculadoradecocina::class)
            ->set('receta', 'T7_MEAL_INEXISTENTE')
            ->assertSet('receta', 'T1_MEAL_SOUP')
            ->assertDontSee('Selecciona una receta para calcular');
    }

    public function test_component_fills_prices_from_the_market(): void
    {
        Cache::flush();
        config(['services.albionkit.pricing_enabled' => true]);

        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => [
                    $this->priceRow('T7_CORN', 'Fort Sterling', 12),
                    $this->priceRow('T5_EGG', 'Fort Sterling', 40),
                    $this->priceRow('T7_MEAT', 'Fort Sterling', 55),
                    $this->priceRow('T7_MEAL_OMELETTE', 'Fort Sterling', 1400),
                ],
                'meta' => ['timestamp' => now()->toIso8601String()],
                'error' => null,
            ]),
        ]);

        Livewire::test(Calculadoradecocina::class)
            ->call('actualizarPrecios')
            ->assertSet('precios.T7_CORN', 12)
            ->assertSet('precios.T5_EGG', 40)
            ->assertSet('preciosVenta.T7_MEAL_OMELETTE', 1400)
            ->assertSet('preciosActualizados', 4)
            ->assertSet('preciosVenta.T7_MEAL_OMELETTE@1', 0);
    }

    private function priceRow(string $itemId, string $city, int $sellMin): array
    {
        $date = '2026-12-14T06:00:00';

        return [
            'item_id' => $itemId,
            'city' => $city,
            'quality' => 1,
            'sell_price_min' => $sellMin,
            'sell_price_min_date' => $date,
            'sell_price_max' => $sellMin,
            'sell_price_max_date' => $date,
            'buy_price_min' => 0,
            'buy_price_min_date' => '0001-01-01T00:00:00',
            'buy_price_max' => 0,
            'buy_price_max_date' => '0001-01-01T00:00:00',
        ];
    }

    public function test_livewire_component_recalculates_and_resets_state(): void
    {
        $component = Livewire::test(Calculadoradecocina::class)
            ->assertSet('receta', 'T7_MEAL_OMELETTE')
            ->assertSet('crafteos', 1)
            ->assertSee('Tortilla de cerdo')
            ->assertSee('Lista de compras');

        $component
            ->set('crafteos', 2)
            ->set('precios.T7_CORN', 10)
            ->set('precios.T5_EGG', 20)
            ->set('precios.T7_MEAT', 30)
            ->set('preciosVenta.T7_MEAL_OMELETTE', 1000);

        $seleccion = $component->viewData('seleccion');

        $this->assertEqualsWithDelta(9163.044068, $seleccion['total_profit'], 0.001);

        $component->set('foco', true);
        $conFoco = $component->viewData('seleccion');

        $this->assertEqualsWithDelta(1 - 1 / 1.77, $conFoco['rrr'], 0.0000001);
        $this->assertGreaterThan($seleccion['total_profit'], $conFoco['total_profit']);

        $component
            ->set('receta', 'T7_MEAL_OMELETTE@1')
            ->set('preciosVenta.T7_MEAL_OMELETTE@1', 1500);

        $this->assertCount(4, $component->viewData('familia'));
        $this->assertSame('Tortilla de cerdo .1', $component->viewData('seleccion')['label']);
        $this->assertEqualsWithDelta(1500, $component->viewData('seleccion')['sale_price'], 0.001);

        $component
            ->set('crafteos', 99999)
            ->assertSet('crafteos', 5000)
            ->call('resetear')
            ->assertSet('crafteos', 1)
            ->assertSet('foco', false)
            ->assertSet('precios.T7_CORN', 0)
            ->assertSet('preciosVenta.T7_MEAL_OMELETTE', 0)
            ->assertSet('receta', 'T7_MEAL_OMELETTE@1');
    }
}
