<?php

namespace App\Console\Commands;

use App\Jobs\ProcessBattle;
use App\Models\Battle;
use App\Services\Albion\AlbionApiClient;
use App\Services\Albion\AllianceLookupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;

class SyncAllianceBattles extends Command
{
    protected $signature = 'app:sync-alliance-battles {allianceId?} {--range=day} {--limit=50} {--force}';

    protected $description = 'Sincroniza las batallas de todos los gremios de una alianza (por defecto HRL)';

    public function handle(AllianceLookupService $lookups, AlbionApiClient $client): int
    {
        $allianceId = $this->argument('allianceId') ?: config('app.hrl_alliance_id');

        if (empty($allianceId)) {
            $this->error('No se indicó allianceId y HRL_ALLIANCE_ID no está configurado.');

            return Command::FAILURE;
        }

        $alliance = $lookups->findById((string) $allianceId);

        if (! $alliance) {
            $this->error("No se pudo consultar la alianza {$allianceId} en Albion.");

            return Command::FAILURE;
        }

        $guildIds = collect($alliance['guilds'] ?? [])
            ->pluck('id')
            ->filter()
            ->unique()
            ->values();

        if ($guildIds->isEmpty()) {
            $this->error("La alianza {$alliance['name']} no devolvió gremios.");

            return Command::FAILURE;
        }

        $this->info("🔍 Alianza {$alliance['name']} — {$guildIds->count()} gremios");

        $range = (string) $this->option('range');
        $limit = max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');

        $candidateIds = collect();

        foreach ($guildIds as $guildId) {
            try {
                $battles = $client->get('battles', [
                    'guildId' => $guildId,
                    'range' => $range,
                    'limit' => $limit,
                    'sort' => 'recent',
                ]);
            } catch (\Throwable $e) {
                $this->warn("  ⚠️ {$guildId}: {$e->getMessage()}");

                continue;
            }

            if (! is_array($battles)) {
                $this->warn("  ⚠️ {$guildId}: respuesta inválida de la API.");

                continue;
            }

            $ids = collect($battles)->pluck('id')->filter();
            $candidateIds = $candidateIds->merge($ids);

            $this->line("  • {$guildId}: {$ids->count()} batallas");
        }

        // Recupera batallas de la alianza que quedaron sin sincronizar por fallos anteriores.
        $pendingIds = Battle::query()
            ->whereNull('events_synced_at')
            ->where('start_time', '>=', now()->subDays(3))
            ->whereHas('participants', fn ($q) => $q->where('alliance_id', $allianceId))
            ->pluck('id');

        $candidateIds = $candidateIds
            ->merge($pendingIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            $this->info('No se encontraron batallas en la ventana consultada.');

            return Command::SUCCESS;
        }

        $completedIds = Battle::query()
            ->whereIn('id', $candidateIds)
            ->whereNotNull('events_synced_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $jobs = [];

        foreach ($candidateIds as $id) {
            if (! $force && in_array($id, $completedIds, true)) {
                continue;
            }

            $jobs[] = new ProcessBattle($id);
        }

        if ($jobs === []) {
            $this->info('✅ Todas las batallas de la alianza ya están sincronizadas.');

            return Command::SUCCESS;
        }

        $this->info('⏳ Encolando '.count($jobs).' batallas...');

        Bus::batch($jobs)->allowFailures()->dispatch();

        $this->info('✅ Los trabajos han sido encolados. Ejecuta "php artisan queue:work" para procesarlos.');

        return Command::SUCCESS;
    }
}
