<?php

namespace App\Services\Albion;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente HTTP para la API pública de Albion.
 *
 * Serializa las peticiones con un lock de caché y reintenta cuando la API
 * responde 429/5xx. Sin esto, un lote de batallas agota el rate limit de
 * Cloudflare (error 1015) y todas las sincronizaciones fallan.
 */
class AlbionApiClient
{
    private const BASE_URL = 'https://gameinfo.albiononline.com/api/gameinfo';

    private const ATTEMPTS = 5;

    private const THROTTLE_LOCK = 'albion-api:throttle';

    private const THROTTLE_TTL = 90;

    /**
     * @return array<mixed>|null
     */
    public function get(string $path, array $query = []): ?array
    {
        $url = self::BASE_URL.'/'.ltrim($path, '/');
        $lastStatus = null;

        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            $response = $this->send($url, $query);
            $lastStatus = $response->status();

            if ($response->successful()) {
                $payload = $response->json();

                return is_array($payload) ? $payload : null;
            }

            if ($lastStatus === 404) {
                return null;
            }

            if (! in_array($lastStatus, [429, 502, 503, 504], true)) {
                throw new RuntimeException("La API de Albion respondió HTTP {$lastStatus} para {$path}.");
            }

            $retryAfter = (int) ($response->header('Retry-After') ?: 0);
            $sleep = $retryAfter > 0 ? $retryAfter : min(30, 5 * $attempt);

            if (! app()->environment('testing')) {
                sleep($sleep);
            }
        }

        throw new RuntimeException("La API de Albion sigue limitando las solicitudes (HTTP {$lastStatus}) para {$path}.");
    }

    private function send(string $url, array $query): Response
    {
        if (app()->environment('testing')) {
            return $this->request($url, $query);
        }

        $lock = Cache::lock(self::THROTTLE_LOCK, self::THROTTLE_TTL);
        $lock->block(self::THROTTLE_TTL);

        try {
            $response = $this->request($url, $query);
            usleep(500_000);

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function request(string $url, array $query): Response
    {
        return Http::timeout(60)
            ->connectTimeout(10)
            ->acceptJson()
            ->withHeaders(['User-Agent' => 'Linhir-Guild-System/1.0'])
            ->get($url, $query);
    }
}
