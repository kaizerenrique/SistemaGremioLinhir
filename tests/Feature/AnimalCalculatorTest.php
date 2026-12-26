<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Calculadoras\Calculadoradecrianza;
use App\Services\Farming\AnimalCalculator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AnimalCalculatorTest extends TestCase
{
    private function calculator(): AnimalCalculator
    {
        return app(AnimalCalculator::class);
    }

    public function test_breeding_profit_matches_the_spreadsheet(): void
    {
        $results = $this->calculator()->calculate(
            ['chicken' => ['baby' => 7777, 'grown' => 8368, 'food' => 451]],
            ['plots' => 16, 'premium' => true, 'focus' => true]
        );

        $fila = $results['chicken'];

        $this->assertEqualsWithDelta(144, $fila['breeding']['animals'], 0.001);
        $this->assertEqualsWithDelta(201.6, $fila['new_babies'], 0.001);
        $this->assertEqualsWithDelta(1296, $fila['food_units'], 0.001);
        $this->assertEqualsWithDelta(1126667.52, $fila['breeding']['adult_revenue'], 0.001);
        $this->assertEqualsWithDelta(1567843.2, $fila['breeding']['offspring_value'], 0.001);
        $this->assertEqualsWithDelta(1119888, $fila['breeding']['baby_cost'], 0.001);
        $this->assertEqualsWithDelta(584496, $fila['breeding']['food_cost'], 0.001);
        $this->assertEqualsWithDelta(990126.72, $fila['breeding']['profit'], 0.001);
    }

    public function test_butcher_profit_matches_the_spreadsheet(): void
    {
        $calculator = $this->calculator();
        $options = ['plots' => 16, 'premium' => true, 'focus' => true, 'city_bonus' => true];

        $sinCarne = $calculator->calculate(['chicken' => ['baby' => 7777, 'food' => 451]], $options)['chicken'];
        $conCarne = $calculator->calculate(
            ['chicken' => ['baby' => 7777, 'food' => 451, 'meat' => 100]],
            $options
        )['chicken'];

        $this->assertEqualsWithDelta(3157.056, $sinCarne['butcher']['units'], 0.001);
        $this->assertEqualsWithDelta(-136540.8, $sinCarne['butcher']['profit'], 0.001);
        $this->assertEqualsWithDelta(3157.056 * 100 * 0.935, $conCarne['butcher']['revenue'], 0.001);
        $this->assertEqualsWithDelta(158643.936, $conCarne['butcher']['profit'], 0.001);
    }

    public function test_product_profit_only_discounts_food(): void
    {
        $calculator = $this->calculator();
        $options = ['plots' => 16, 'premium' => true, 'focus' => true, 'city_bonus' => true];

        $resultados = $calculator->calculate(
            [
                'chicken' => ['food' => 451],
                'goat' => ['food' => 451],
                'pig' => ['food' => 451, 'product' => 500],
            ],
            $options
        );

        $this->assertEqualsWithDelta(2880, $resultados['chicken']['product']['units'], 0.001);
        $this->assertEqualsWithDelta(-584496, $resultados['chicken']['product']['profit'], 0.001);
        $this->assertNull($resultados['pig']['product']);
        $this->assertSame('T4_MILK', $resultados['goat']['items']['product']['id']);

        $conPrecio = $calculator->calculate(
            ['chicken' => ['food' => 451, 'product' => 500]],
            $options
        )['chicken'];

        $this->assertEqualsWithDelta(2880 * 500 * 0.935, $conPrecio['product']['revenue'], 0.001);
        $this->assertEqualsWithDelta(761904, $conPrecio['product']['profit'], 0.001);
    }

    public function test_focus_tax_and_city_bonus_follow_the_spreadsheet(): void
    {
        $calculator = $this->calculator();

        $sinFoco = $calculator->calculate(['chicken' => ['baby' => 100]], ['plots' => 16])['chicken'];
        $conFoco = $calculator->calculate(['chicken' => ['baby' => 100]], ['plots' => 16, 'focus' => true])['chicken'];

        $this->assertEqualsWithDelta(60, $sinFoco['offspring'], 0.001);
        $this->assertEqualsWithDelta(86.4, $sinFoco['new_babies'], 0.001);
        $this->assertEqualsWithDelta(140, $conFoco['offspring'], 0.001);
        $this->assertEqualsWithDelta(201.6, $conFoco['new_babies'], 0.001);

        $this->assertEqualsWithDelta(0.065, $calculator->taxRate(true), 0.0001);
        $this->assertEqualsWithDelta(0.105, $calculator->taxRate(false), 0.0001);
        $this->assertEqualsWithDelta(0.04, $calculator->taxRate(true, AnimalCalculator::SALE_DIRECT), 0.0001);
        $this->assertEqualsWithDelta(0.08, $calculator->taxRate(false, AnimalCalculator::SALE_DIRECT), 0.0001);

        $this->assertEqualsWithDelta(2985.984, $calculator->meatUnitsFor(16, false), 0.001);
        $this->assertEqualsWithDelta(2592, $calculator->productUnitsFor(16, false), 0.001);
        $this->assertEqualsWithDelta(39657.6, $calculator->stationFeeFor(16, 340), 0.001);
        $this->assertSame(16, $calculator->clampPlots(99));
    }

    public function test_summary_adds_every_animal_of_each_model(): void
    {
        $calculator = $this->calculator();
        $resultados = $calculator->calculate(
            [
                'chicken' => ['baby' => 7777, 'grown' => 8368, 'food' => 451],
                'goat' => ['baby' => 1000, 'grown' => 2000, 'food' => 100, 'meat' => 50, 'product' => 300],
            ],
            ['plots' => 16, 'premium' => true, 'focus' => true, 'city_bonus' => true]
        );

        $resumen = $calculator->summarize($resultados);

        $this->assertSame(
            (int) round($resultados['chicken']['breeding']['profit'] + $resultados['goat']['breeding']['profit']),
            $resumen[AnimalCalculator::MODEL_BREEDING]
        );
        $this->assertSame(
            (int) round($resultados['chicken']['butcher']['profit'] + $resultados['goat']['butcher']['profit']),
            $resumen[AnimalCalculator::MODEL_BUTCHER]
        );
        $this->assertSame(
            (int) round($resultados['chicken']['product']['profit'] + $resultados['goat']['product']['profit']),
            $resumen[AnimalCalculator::MODEL_PRODUCT]
        );
    }

    public function test_public_calculator_page_renders(): void
    {
        $this->get('/calculadora-de-crianza')
            ->assertOk()
            ->assertSee('Calculadora de Crianza');
    }

    public function test_component_fills_prices_from_the_market(): void
    {
        Cache::flush();
        config(['services.albionkit.pricing_enabled' => true]);

        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => [
                    $this->priceRow('T3_FARM_CHICKEN_BABY', 'Fort Sterling', 7000),
                    $this->priceRow('T3_FARM_CHICKEN_GROWN', 'Fort Sterling', 8300),
                    $this->priceRow('T3_WHEAT', 'Fort Sterling', 450),
                    $this->priceRow('T3_MEAT', 'Fort Sterling', 60),
                    $this->priceRow('T3_EGG', 'Fort Sterling', 250),
                ],
                'meta' => ['timestamp' => now()->toIso8601String()],
                'error' => null,
            ]),
        ]);

        Livewire::test(Calculadoradecrianza::class)
            ->call('actualizarPrecios')
            ->assertSet('precios.chicken.baby', 7000)
            ->assertSet('precios.chicken.grown', 8300)
            ->assertSet('precios.chicken.food', 450)
            ->assertSet('precios.chicken.meat', 60)
            ->assertSet('precios.chicken.product', 250)
            ->assertSet('precios.goat.baby', 0)
            ->assertSet('preciosActualizados', 5);
    }

    public function test_livewire_component_recalculates_and_resets_state(): void
    {
        $component = Livewire::test(Calculadoradecrianza::class)
            ->assertSet('parcelas', 1)
            ->assertSee('Crianza')
            ->assertSee('Carnicería')
            ->assertSee('Productos')
            ->assertSee('Gallina');

        $component
            ->set('parcelas', 16)
            ->set('premium', true)
            ->set('foco', true)
            ->set('precios.chicken.baby', 7777)
            ->set('precios.chicken.grown', 8368)
            ->set('precios.chicken.food', 451);

        $resultados = $component->viewData('resultados');

        $this->assertEqualsWithDelta(990126.72, $resultados['chicken']['breeding']['profit'], 0.001);
        $this->assertSame(990127, $component->viewData('resumen')[AnimalCalculator::MODEL_BREEDING]);
        $this->assertSame(144, $component->viewData('animales'));
        $this->assertEqualsWithDelta(1296, $component->viewData('comida'), 0.001);

        $component
            ->set('parcelas', 99)
            ->assertSet('parcelas', 16)
            ->call('resetear')
            ->assertSet('parcelas', 1)
            ->assertSet('premium', false)
            ->assertSet('foco', false)
            ->assertSet('bonoCiudad', false)
            ->assertSet('precios.chicken.baby', 0)
            ->assertSet('precios.chicken.food', 0)
            ->assertSet('modoVenta', AnimalCalculator::SALE_ORDER);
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
}
