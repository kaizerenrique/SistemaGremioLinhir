<?php

namespace App\Livewire\Modulo\Calculadoras;

use App\Services\Farming\CropCalculator;
use Livewire\Component;

class Calculadoradecultivos extends Component
{
    public $premium = false;

    public $foco = false;

    public $ciudadIsla = '';

    public $modoVenta = CropCalculator::SALE_ORDER;

    public $parcelas = 1;

    /**
     * Precios por cultivo: ['carrot' => ['seed' => 0, 'product' => 0], ...].
     *
     * @var array<string, array{seed: int|float|string, product: int|float|string}>
     */
    public array $precios = [];

    public function mount(): void
    {
        $this->parcelas = 1;
        $this->reiniciarPrecios();
    }

    public function updatedParcelas($value): void
    {
        $this->parcelas = app(CropCalculator::class)->clampPlots((int) $value);
    }

    public function impuestos(): float
    {
        return app(CropCalculator::class)->taxRate($this->premium, $this->modoVenta) * 100;
    }

    public function render()
    {
        $calculator = app(CropCalculator::class);

        $resultados = $calculator->calculate($this->precios, [
            'plots' => $this->parcelas,
            'premium' => $this->premium,
            'focus' => $this->foco,
            'city' => $this->ciudadIsla,
            'sale_mode' => $this->modoVenta,
        ]);

        $grupos = [];

        foreach ($resultados as $key => $resultado) {
            $grupos[$resultado['group']][$key] = $resultado;
        }

        $resumen = $calculator->summarize($resultados, [
            'premium' => $this->premium,
            'sale_mode' => $this->modoVenta,
        ]);

        return view('livewire.modulo.calculadoras.calculadoradecultivos', [
            'grupos' => $grupos,
            'resumen' => $resumen,
            'ciudades' => $calculator->cities(),
            'spots' => $calculator->spotsFor((int) $this->parcelas),
            'imp' => $resumen['tax_rate'] * 100,
        ]);
    }

    public function resetear(): void
    {
        $this->premium = false;
        $this->foco = false;
        $this->ciudadIsla = '';
        $this->modoVenta = CropCalculator::SALE_ORDER;
        $this->parcelas = 1;
        $this->reiniciarPrecios();
    }

    private function reiniciarPrecios(): void
    {
        $this->precios = [];

        foreach (app(CropCalculator::class)->crops() as $key => $crop) {
            $this->precios[$key] = [
                'seed' => 0,
                'product' => 0,
            ];
        }
    }
}
