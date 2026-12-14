<?php

namespace App\Services\Market;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Consulta el valor de referencia de ítems en AlbionKit.
 *
 * El valor de referencia es la mediana de las ofertas de venta de las
 * ciudades reales (sin Black Market), con el Black Market como respaldo
 * cuando ningún mercado urbano tiene ofertas.
 */
class AlbionMarketPriceService
{
    private const CACHE_TTL_SECONDS = 1800;

    private const FAILURE_TTL_SECONDS = 60;

    private const CHUNK_SIZE = 50;

    private const BLACK_MARKET = 'Black Market';

    /**
     * @param  array<int, array{item_id: string, quality: int|string|null}>  $pairs
     * @return array<string, array{
     *     unit_price: int|null,
     *     source: string|null,
     *     cities: int,
     *     city_min: int|null,
     *     city_median: int|null,
     *     black_market: int|null,
     *     fetched_at: string|null
     * }>
     */
    public function referencePrices(array $pairs): array
    {
        $normalized = [];

        foreach ($pairs as $pair) {
            $itemId = strtoupper(trim((string) ($pair['item_id'] ?? '')));

            if ($itemId === '' || ! preg_match('/^[A-Z0-9_@]+$/', $itemId)) {
                continue;
            }

            $quality = max(1, (int) ($pair['quality'] ?? 1));

            $normalized[$this->key($itemId, $quality)] = [
                'item_id' => $itemId,
                'quality' => $quality,
            ];
        }

        if ($normalized === [] || ! (bool) config('services.albionkit.pricing_enabled', true)) {
            return [];
        }

        $resolved = [];
        $missingByQuality = [];

        $cacheKeys = [];

        foreach ($normalized as $key => $pair) {
            $cacheKeys[$key] = $this->cacheKey($pair['item_id'], $pair['quality']);
        }

        $cachedPrices = Cache::many(array_values($cacheKeys));

        foreach ($normalized as $key => $pair) {
            $cached = $cachedPrices[$cacheKeys[$key]] ?? null;

            if (is_array($cached)) {
                $resolved[$key] = $cached;

                continue;
            }

            $missingByQuality[$pair['quality']][$key] = $pair['item_id'];
        }

        $pendingRequests = [];

        foreach ($missingByQuality as $quality => $items) {
            foreach (array_chunk($items, self::CHUNK_SIZE, true) as $chunk) {
                $pendingRequests[] = [
                    'quality' => (int) $quality,
                    'items' => $chunk,
                ];
            }
        }

        $rowsByRequest = $this->fetchPrices($pendingRequests);

        foreach ($pendingRequests as $index => $pending) {
            $rows = $rowsByRequest[$index] ?? null;

            foreach ($pending['items'] as $key => $itemId) {
                $price = $rows === null
                    ? $this->emptyPrice()
                    : $this->extractPrice($rows, $itemId);

                Cache::put(
                    $this->cacheKey($itemId, $pending['quality']),
                    $price,
                    $rows === null ? self::FAILURE_TTL_SECONDS : self::CACHE_TTL_SECONDS
                );

                $resolved[$key] = $price;
            }
        }

        $result = [];

        foreach ($normalized as $key => $pair) {
            $result[$key] = $resolved[$key] ?? $this->emptyPrice();
        }

        return $result;
    }

    /**
     * Ejecuta los lotes en paralelo para no encadenar la latencia de cada
     * calidad en la carga de la página de reequipos.
     *
     * @param  array<int, array{quality: int, items: array<string, string>}>  $pendingRequests
     * @return array<int, array<int, array<string, mixed>>|null>
     */
    private function fetchPrices(array $pendingRequests): array
    {
        if ($pendingRequests === []) {
            return [];
        }

        $url = rtrim((string) config('services.albionkit.base_url'), '/').'/market/prices';
        $region = (string) config('services.albionkit.region', 'west');

        try {
            $responses = Http::pool(function (Pool $pool) use ($pendingRequests, $url, $region) {
                foreach ($pendingRequests as $index => $pending) {
                    $pool->as((string) $index)
                        ->acceptJson()
                        ->timeout(10)
                        ->get($url, [
                            'items' => implode(',', array_values($pending['items'])),
                            'region' => $region,
                            'quality' => $pending['quality'],
                        ]);
                }
            });
        } catch (Throwable) {
            return [];
        }

        $rowsByRequest = [];

        foreach ($pendingRequests as $index => $pending) {
            $rowsByRequest[$index] = $this->parseResponse($responses[(string) $index] ?? null);
        }

        return $rowsByRequest;
    }

    /**
     * @return array<int, array<string, mixed>>|null null cuando la consulta falla.
     */
    private function parseResponse(mixed $response): ?array
    {
        if (! $response instanceof Response || ! $response->successful()) {
            return null;
        }

        $payload = $response->json();

        if (! is_array($payload) || ! empty($payload['error']) || ! is_array($payload['data'] ?? null)) {
            return null;
        }

        return $payload['data'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function extractPrice(array $rows, string $itemId): array
    {
        $citySells = [];
        $blackMarketBid = null;

        foreach ($rows as $row) {
            if (($row['item_id'] ?? null) !== $itemId) {
                continue;
            }

            if (($row['city'] ?? null) === self::BLACK_MARKET) {
                $bid = (int) ($row['buy_price_max'] ?? 0);

                if ($bid > 0) {
                    $blackMarketBid = max($blackMarketBid ?? 0, $bid);
                }

                continue;
            }

            $sellMin = (int) ($row['sell_price_min'] ?? 0);

            if ($sellMin > 0) {
                $citySells[] = $sellMin;
            }
        }

        $cityMedian = $citySells !== [] ? (int) round($this->median($citySells)) : null;

        return [
            'unit_price' => $cityMedian ?? $blackMarketBid,
            'source' => $cityMedian !== null ? 'cities' : ($blackMarketBid !== null ? 'black_market' : null),
            'cities' => count($citySells),
            'city_min' => $citySells !== [] ? min($citySells) : null,
            'city_median' => $cityMedian,
            'black_market' => $blackMarketBid,
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    private function emptyPrice(): array
    {
        return [
            'unit_price' => null,
            'source' => null,
            'cities' => 0,
            'city_min' => null,
            'city_median' => null,
            'black_market' => null,
            'fetched_at' => null,
        ];
    }

    private function median(array $values): float
    {
        sort($values);

        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? (float) $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    private function key(string $itemId, int $quality): string
    {
        return $itemId.'|'.$quality;
    }

    private function cacheKey(string $itemId, int $quality): string
    {
        return sprintf(
            'albionkit:prices:%s:%s:%d',
            (string) config('services.albionkit.region', 'west'),
            $itemId,
            $quality
        );
    }
}
