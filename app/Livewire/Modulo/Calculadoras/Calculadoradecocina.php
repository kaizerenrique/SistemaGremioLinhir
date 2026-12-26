<?php

namespace App\Livewire\Modulo\Calculadoras;

use App\Services\Cooking\CookingCalculator;
use App\Services\Market\AlbionMarketPriceService;
use Livewire\Component;

class Calculadoradecocina extends Component
{
    public string $receta = 'T7_MEAL_OMELETTE';

    public $crafteos = 1;

    public bool $premium = false;

    public bool $foco = false;

    public bool $bonoCiudad = false;

    public string $modoVenta = CookingCalculator::SALE_ORDER;

    public $tarifaEstacion = 340;

    public int $nivelMaestria = 1;

    public $famaActual = 0;

    /**
     * Nivel de cada especialidad: ['omelette' => 1, ...].
     *
     * @var array<string, int|float|string>
     */
    public array $niveles = [];

    /**
     * Precio unitario por ingrediente: ['T7_CORN' => 0, ...].
     *
     * @var array<string, int|float|string>
     */
    public array $precios = [];

    /**
     * Precio unitario de venta por receta: ['T7_MEAL_OMELETTE' => 0, ...].
     *
     * @var array<string, int|float|string>
     */
    public array $preciosVenta = [];

    public ?int $preciosActualizados = null;

    public function mount(): void
    {
        $calculator = app(CookingCalculator::class);

        if (! isset($calculator->recipes()[$this->receta])) {
            $this->receta = (string) array_key_first($calculator->recipes());
        }

        $this->resetear();
    }

    /**
     * Si llega una receta inexistente (por ejemplo un snapshot antiguo) se
     * vuelve a la primera del catálogo para no dejar la vista vacía.
     */
    public function updatedReceta($value): void
    {
        $recipes = app(CookingCalculator::class)->recipes();

        if (! isset($recipes[$value])) {
            $this->receta = (string) array_key_first($recipes);
        }
    }

    public function updatedCrafteos($value): void
    {
        $this->crafteos = app(CookingCalculator::class)->clampCrafts((int) $value);
    }

    public function updatedTarifaEstacion($value): void
    {
        $this->tarifaEstacion = max(0, (float) $value);
    }

    public function updatedNivelMaestria($value): void
    {
        $this->nivelMaestria = app(CookingCalculator::class)->clampLevel($value);
    }

    /**
     * Recalcula los niveles de especialidad sobre los límites permitidos.
     */
    public function updatedNiveles(): void
    {
        $calculator = app(CookingCalculator::class);

        foreach ($this->niveles as $key => $level) {
            $this->niveles[$key] = $calculator->clampLevel($level);
        }
    }

    public function actualizarPrecios(): void
    {
        $calculator = app(CookingCalculator::class);
        $recipes = $calculator->recipes();
        $itemIds = $calculator->marketItemIds($this->receta);

        $prices = app(AlbionMarketPriceService::class)->referencePrices(
            array_map(fn (string $id) => ['item_id' => $id, 'quality' => 1], $itemIds)
        );

        $actualizados = 0;

        foreach ($itemIds as $itemId) {
            $unitPrice = $prices[$itemId.'|1']['unit_price'] ?? null;

            if ($unitPrice === null) {
                continue;
            }

            if (isset($recipes[$itemId])) {
                $this->preciosVenta[$itemId] = (int) round($unitPrice);
            } else {
                $this->precios[$itemId] = (int) round($unitPrice);
            }

            $actualizados++;
        }

        $this->preciosActualizados = $actualizados;
    }

    public function resetear(): void
    {
        $calculator = app(CookingCalculator::class);

        $this->crafteos = 1;
        $this->premium = false;
        $this->foco = false;
        $this->bonoCiudad = false;
        $this->modoVenta = CookingCalculator::SALE_ORDER;
        $this->tarifaEstacion = config('cooking.station_fee', 340);
        $this->nivelMaestria = 1;
        $this->famaActual = 0;
        $this->niveles = $calculator->defaultLevels();
        $this->precios = array_fill_keys(array_keys($calculator->ingredients()), 0);
        $this->preciosVenta = array_fill_keys(array_keys($calculator->recipes()), 0);
        $this->preciosActualizados = null;
    }

    public function render()
    {
        $calculator = app(CookingCalculator::class);

        $options = [
            'crafts' => (int) $this->crafteos,
            'premium' => $this->premium,
            'focus' => $this->foco,
            'city_bonus' => $this->bonoCiudad,
            'sale_mode' => $this->modoVenta,
            'station_fee' => (float) $this->tarifaEstacion,
            'levels' => $this->niveles,
        ];

        $precios = array_map('floatval', $this->precios + $this->preciosVenta);
        $familia = $calculator->family($this->receta, $precios, $options);
        $seleccion = $familia[$this->receta] ?? [];

        return view('livewire.modulo.calculadoras.calculadoradecocina', [
            'familia' => $familia,
            'seleccion' => $seleccion,
            'compras' => $seleccion === [] ? null : $calculator->shoppingList([$seleccion]),
            'maestria' => $seleccion === [] ? null : $calculator->masteryStudy($seleccion, $this->nivelMaestria, (float) $this->famaActual),
            'ranking' => $calculator->powerLevel($precios, $options),
            'recetas' => $calculator->recipes(),
            'especialidades' => $calculator->specialties(),
            'impuesto' => $calculator->taxRate($this->premium, $this->modoVenta) * 100,
        ]);
    }
}
