<?php

namespace App\Livewire\Modulo\Calculadoras;

use App\Services\Farming\AnimalCalculator;
use App\Services\Market\AlbionMarketPriceService;
use Livewire\Component;

class Calculadoradecrianza extends Component
{
    public bool $premium = false;

    public bool $foco = false;

    public bool $bonoCiudad = false;

    public string $modoVenta = AnimalCalculator::SALE_ORDER;

    public $parcelas = 1;

    public $tarifaEstacion = 0;

    /**
     * Precio por animal y campo: ['chicken' => ['baby' => 0, 'grown' => 0, ...]].
     *
     * @var array<string, array<string, int|float|string>>
     */
    public array $precios = [];

    public ?int $preciosActualizados = null;

    public function mount(): void
    {
        $this->parcelas = (int) config('crianza.plots.min', 1);
        $this->tarifaEstacion = (float) config('crianza.station_fee', 0);
        $this->reiniciarPrecios();
    }

    public function updatedParcelas($value): void
    {
        $this->parcelas = app(AnimalCalculator::class)->clampPlots((int) $value);
    }

    public function updatedTarifaEstacion($value): void
    {
        $this->tarifaEstacion = max(0, (float) $value);
    }

    public function impuestos(): float
    {
        return app(AnimalCalculator::class)->taxRate($this->premium, $this->modoVenta) * 100;
    }

    public function actualizarPrecios(): void
    {
        $calculator = app(AnimalCalculator::class);
        $items = [];

        foreach ($calculator->animals() as $key => $animal) {
            foreach ($calculator->priceFields() as $field) {
                $itemId = $animal[$field] ?? null;

                if ($itemId !== null) {
                    $items[$key.'.'.$field] = (string) $itemId;
                }
            }
        }

        $unique = array_values(array_unique($items));

        $prices = $unique === [] ? [] : app(AlbionMarketPriceService::class)->referencePrices(
            array_map(fn (string $id) => ['item_id' => $id, 'quality' => 1], $unique)
        );

        $actualizados = 0;

        foreach ($items as $path => $itemId) {
            $unitPrice = $prices[$itemId.'|1']['unit_price'] ?? null;

            if ($unitPrice === null) {
                continue;
            }

            [$animalKey, $field] = explode('.', $path, 2);
            $this->precios[$animalKey][$field] = (int) round($unitPrice);
            $actualizados++;
        }

        $this->preciosActualizados = $actualizados;
    }

    public function resetear(): void
    {
        $this->premium = false;
        $this->foco = false;
        $this->bonoCiudad = false;
        $this->modoVenta = AnimalCalculator::SALE_ORDER;
        $this->parcelas = (int) config('crianza.plots.min', 1);
        $this->tarifaEstacion = (float) config('crianza.station_fee', 0);
        $this->reiniciarPrecios();
    }

    public function render()
    {
        $calculator = app(AnimalCalculator::class);

        $resultados = $calculator->calculate($this->precios, [
            'plots' => (int) $this->parcelas,
            'premium' => $this->premium,
            'focus' => $this->foco,
            'city_bonus' => $this->bonoCiudad,
            'sale_mode' => $this->modoVenta,
            'station_fee' => (float) $this->tarifaEstacion,
        ]);

        return view('livewire.modulo.calculadoras.calculadoradecrianza', [
            'resultados' => $resultados,
            'resumen' => $calculator->summarize($resultados),
            'animales' => $calculator->slotsFor((int) $this->parcelas),
            'comida' => $calculator->foodUnitsFor((int) $this->parcelas),
            'impuesto' => $this->impuestos(),
        ]);
    }

    private function reiniciarPrecios(): void
    {
        $calculator = app(AnimalCalculator::class);
        $precios = [];

        foreach ($calculator->animals() as $key => $animal) {
            foreach ($calculator->priceFields() as $field) {
                $precios[$key][$field] = 0;
            }
        }

        $this->precios = $precios;
        $this->preciosActualizados = null;
    }
}
