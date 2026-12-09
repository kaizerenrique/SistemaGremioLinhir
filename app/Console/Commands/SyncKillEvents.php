<?php

namespace App\Console\Commands;

use App\Models\KillEvent;
use App\Models\Personaje;
use App\Services\Albion\AlbionApiClient;
use App\Services\Albion\KillEventSyncService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Detecta muertes recientes de miembros de Linhir, incluidas las que ocurren
 * en enfrentamientos que Albion no registra como batalla.
 *
 * La API pública no permite filtrar el feed global por gremio de la víctima,
 * por eso se consultan las muertes de los miembros en tandas rotativas.
 */
class SyncKillEvents extends Command
{
    protected $signature = 'app:sync-kill-events {--members=60} {--hours=12}';

    protected $description = 'Sincroniza muertes recientes de Linhir, incluyendo enfrentamientos sin batalla.';

    private const CURSOR_KEY = 'albion:deaths:cursor';

    public function handle(AlbionApiClient $client, KillEventSyncService $syncService): int
    {
        $guildId = config('app.linhir_gremio_id');

        if (! $guildId) {
            $this->error('LINHIR_GREMIO_ID no está configurado.');

            return Command::FAILURE;
        }

        $members = Personaje::query()
            ->where('GuildId', $guildId)
            ->where('miembro', true)
            ->whereNotNull('Id_albion')
            ->orderBy('id')
            ->pluck('Id_albion')
            ->unique()
            ->values()
            ->all();

        if ($members === []) {
            $this->warn('No hay personajes de Linhir para consultar.');

            return Command::SUCCESS;
        }

        $chunkSize = max(1, (int) $this->option('members'));
        $cutoff = now()->subHours(max(1, (int) $this->option('hours')));
        $cursor = (int) Cache::get(self::CURSOR_KEY, 0) % count($members);
        $batch = array_slice(array_merge($members, $members), $cursor, min($chunkSize, count($members)));

        Cache::put(
            self::CURSOR_KEY,
            ($cursor + count($batch)) % count($members),
            now()->addDay()
        );

        $stored = 0;

        foreach ($batch as $playerId) {
            $deaths = $client->get("players/{$playerId}/deaths", ['limit' => 10, 'offset' => 0]);

            if (! is_array($deaths) || ! array_is_list($deaths)) {
                continue;
            }

            foreach ($deaths as $death) {
                if (! is_array($death)) {
                    continue;
                }

                if (($death['Victim']['GuildId'] ?? null) !== $guildId) {
                    continue;
                }

                $timestamp = ! empty($death['TimeStamp']) ? Carbon::parse($death['TimeStamp']) : null;
                if (! $timestamp || $timestamp->lt($cutoff)) {
                    continue;
                }

                if (KillEvent::query()->whereKey($death['EventId'] ?? 0)->exists()) {
                    continue;
                }

                $syncService->store($death, $syncService->battleIdIfKnown($death['BattleId'] ?? null));
                $stored++;
            }
        }

        $this->info("✅ Muertes nuevas de Linhir: {$stored} (".count($batch).' personajes consultados)');

        return Command::SUCCESS;
    }
}
