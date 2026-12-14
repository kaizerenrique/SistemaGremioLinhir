<?php

namespace Tests\Feature;

use App\Models\GoldPrice;
use App\Traits\AlbionEconomia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoldPriceSyncTest extends TestCase
{
    use RefreshDatabase;

    private function subject(): object
    {
        return new class {
            use AlbionEconomia;
        };
    }

    public function test_stores_price_from_albionkit_response(): void
    {
        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => [
                    ['price' => 9911, 'timestamp' => '2026-12-14T07:00:00'],
                ],
                'meta' => ['timestamp' => '2026-12-14T07:34:00.566Z'],
                'error' => null,
            ]),
        ]);

        $resultado = $this->subject()->consultarvalordeloro();

        $this->assertSame('success', $resultado['status']);
        $this->assertSame(9911, $resultado['precio_actual']);
        $this->assertDatabaseHas('gold_prices', ['price' => 9911]);
        $this->assertSame('2026-12-14 07:00:00', GoldPrice::latest('id')->first()->timestamp->toDateTimeString());
    }

    public function test_reports_no_change_when_price_matches_last_record(): void
    {
        GoldPrice::create(['price' => 9911, 'timestamp' => '2026-12-14T06:00:00']);

        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => [
                    ['price' => 9911, 'timestamp' => '2026-12-14T07:00:00'],
                ],
                'meta' => ['timestamp' => '2026-12-14T07:34:00.566Z'],
                'error' => null,
            ]),
        ]);

        $resultado = $this->subject()->consultarvalordeloro();

        $this->assertSame('no-change', $resultado['status']);
        $this->assertSame(1, GoldPrice::count());
    }

    public function test_returns_error_when_api_payload_has_error(): void
    {
        GoldPrice::create(['price' => 9800, 'timestamp' => '2026-12-14T06:00:00']);

        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => [],
                'meta' => ['timestamp' => '2026-12-14T07:34:00.566Z'],
                'error' => 'Region no soportada',
            ]),
        ]);

        $resultado = $this->subject()->consultarvalordeloro();

        $this->assertSame('error', $resultado['status']);
        $this->assertSame(9800, $resultado['precio_actual']);
        $this->assertSame(1, GoldPrice::count());
    }
}
