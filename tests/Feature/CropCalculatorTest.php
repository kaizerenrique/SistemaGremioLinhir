<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Calculadoras\Calculadoradecultivos;
use App\Services\Farming\CropCalculator;
use Livewire\Livewire;
use Tests\TestCase;

class CropCalculatorTest extends TestCase
{
    private function calculator(): CropCalculator
    {
        return app(CropCalculator::class);
    }

    public function test_calculates_standard_yield_without_premium_or_focus(): void
    {
        $results = $this->calculator()->calculate(
            ['carrot' => ['seed' => 100, 'product' => 100]],
            ['plots' => 1]
        );

        $carrot = $results['carrot'];

        $this->assertEqualsWithDelta(40.5, $carrot['yield'], 0.001);
        $this->assertEqualsWithDelta(0.0, $carrot['seeds_returned'], 0.001);
        $this->assertEqualsWithDelta(9.0, $carrot['seeds_to_buy'], 0.001);
        $this->assertSame(2725, $carrot['profit']);
    }

    public function test_premium_and_city_bonus_apply_only_to_matching_crops(): void
    {
        $results = $this->calculator()->calculate(
            [
                'carrot' => ['seed' => 0, 'product' => 100],
                'wheat' => ['seed' => 0, 'product' => 100],
                'potato' => ['seed' => 0, 'product' => 100],
            ],
            ['plots' => 1, 'premium' => true, 'city' => 'Martlock']
        );

        $this->assertEqualsWithDelta(81.0, $results['carrot']['yield'], 0.001);
        $this->assertFalse($results['carrot']['has_city_bonus']);

        $this->assertEqualsWithDelta(89.1, $results['wheat']['yield'], 0.001);
        $this->assertTrue($results['wheat']['has_city_bonus']);

        $this->assertEqualsWithDelta(89.1, $results['potato']['yield'], 0.001);
        $this->assertTrue($results['potato']['has_city_bonus']);
        $this->assertSame('Martlock', $results['potato']['bonus_city']);
    }

    public function test_focus_on_t1_returns_surplus_seeds_and_pays_tax_on_them(): void
    {
        $results = $this->calculator()->calculate(
            ['carrot' => ['seed' => 100, 'product' => 100]],
            ['plots' => 1, 'premium' => true, 'focus' => true]
        );

        $carrot = $results['carrot'];

        $this->assertEqualsWithDelta(18.0, $carrot['seeds_returned'], 0.001);
        $this->assertEqualsWithDelta(0.0, $carrot['seeds_to_buy'], 0.001);
        $this->assertEqualsWithDelta(9.0, $carrot['surplus_seeds'], 0.001);
        $this->assertEqualsWithDelta(900.0, $carrot['surplus_seed_revenue'], 0.001);
        $this->assertEqualsWithDelta(585.0, $carrot['market_tax'], 0.001);
        $this->assertSame(8415, $carrot['profit']);
    }

    public function test_seed_return_uses_fractional_expectation_instead_of_rounding(): void
    {
        $results = $this->calculator()->calculate(
            ['pumpkin' => ['seed' => 30000, 'product' => 950]],
            ['plots' => 1]
        );

        $pumpkin = $results['pumpkin'];

        $this->assertEqualsWithDelta(8.3997, $pumpkin['seeds_returned'], 0.0001);
        $this->assertEqualsWithDelta(0.6003, $pumpkin['seeds_to_buy'], 0.0001);
        $this->assertSame(16426, $pumpkin['profit']);
    }

    public function test_direct_sale_skips_setup_fee(): void
    {
        $calculator = $this->calculator();

        $this->assertEqualsWithDelta(0.105, $calculator->taxRate(false, CropCalculator::SALE_ORDER), 0.0001);
        $this->assertEqualsWithDelta(0.08, $calculator->taxRate(false, CropCalculator::SALE_DIRECT), 0.0001);
        $this->assertEqualsWithDelta(0.065, $calculator->taxRate(true, CropCalculator::SALE_ORDER), 0.0001);
        $this->assertEqualsWithDelta(0.04, $calculator->taxRate(true, CropCalculator::SALE_DIRECT), 0.0001);
        $this->assertSame(CropCalculator::SALE_ORDER, $calculator->normalizeSaleMode('desconocido'));
    }

    public function test_clamps_plots_and_ignores_negative_prices(): void
    {
        $calculator = $this->calculator();

        $this->assertSame(1, $calculator->clampPlots(0));
        $this->assertSame(16, $calculator->clampPlots(99));
        $this->assertSame(18, $calculator->spotsFor(2));

        $carrot = $calculator->calculate(
            ['carrot' => ['seed' => -100, 'product' => -50]],
            ['plots' => 0]
        )['carrot'];

        $this->assertEqualsWithDelta(40.5, $carrot['yield'], 0.001);
        $this->assertSame(0, $carrot['profit']);
    }

    public function test_summarizes_profit_per_day_using_growth_hours(): void
    {
        $calculator = $this->calculator();
        $results = $calculator->calculate(
            ['carrot' => ['seed' => 100, 'product' => 100]],
            ['plots' => 1]
        );

        $summary = $calculator->summarize($results, ['premium' => false]);

        $this->assertSame(2725, $summary['total_profit']);
        $this->assertSame(44, $summary['growth_hours']);
        $this->assertSame(1486, $summary['profit_per_day']);
        $this->assertEqualsWithDelta(0.105, $summary['tax_rate'], 0.0001);
    }

    public function test_public_calculator_page_renders(): void
    {
        $this->get('/calculadora-de-cultivos')
            ->assertOk()
            ->assertSee('Calculadora de Cultivos');
    }

    public function test_livewire_component_recalculates_and_resets_state(): void
    {
        $component = Livewire::test(Calculadoradecultivos::class)
            ->assertSet('parcelas', 1)
            ->assertSet('precios.carrot.seed', 0)
            ->assertSee('Zanahoria')
            ->assertSee('Cultivos Especiales');

        $component
            ->set('parcelas', 2)
            ->set('precios.carrot.seed', 100)
            ->set('precios.carrot.product', 100);

        $this->assertSame(5450, $component->viewData('resumen')['total_profit']);

        $component->set('ciudadIsla', 'Lymhurst');
        $grupos = $component->viewData('grupos');

        $this->assertTrue($grupos['regular']['carrot']['has_city_bonus']);
        $this->assertEqualsWithDelta(89.1, $grupos['regular']['carrot']['yield'], 0.001);
        $component->assertSee('+10%');

        $component
            ->set('parcelas', 99)
            ->assertSet('parcelas', 16)
            ->call('resetear')
            ->assertSet('parcelas', 1)
            ->assertSet('precios.carrot.seed', 0)
            ->assertSet('precios.carrot.product', 0)
            ->assertSet('ciudadIsla', '')
            ->assertSet('modoVenta', CropCalculator::SALE_ORDER);
    }
}
