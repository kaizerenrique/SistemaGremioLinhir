<?php

namespace App\Console\Commands;

use App\Jobs\ProcessBattle;
use App\Models\Battle;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

class SyncBattles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:sync-battles {guildId?} {--range=week} {--limit=50} {--force}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincroniza batallas del gremio usando colas';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $guildId = $this->argument('guildId') ?? config('app.linhir_gremio_id');
        $range = $this->option('range');
        $limit = (int) $this->option('limit');
        $force = $this->option('force');

        if (! $guildId) {
            $this->error('No se proporcionó un guildId.');

            return Command::FAILURE;
        }

        $this->info("🔍 Obteniendo batallas del gremio: $guildId");

        $url = 'https://gameinfo.albiononline.com/api/gameinfo/battles';
        $response = Http::get($url, [
            'guildId' => $guildId,
            'range' => $range,
            'limit' => $limit,
            'sort' => 'recent',
        ]);

        if (! $response->successful()) {
            $this->error('Error al obtener la lista de batallas.');

            return Command::FAILURE;
        }

        $battles = $response->json();
        $battles = is_array($battles) ? $battles : [];

        if (empty($battles)) {
            $this->warn('No se encontraron batallas nuevas en la ventana consultada.');
        } else {
            $this->info('📊 Se encontraron '.count($battles).' batallas.');
        }

        // Recupera batallas que quedaron sin sincronizar por fallos anteriores.
        $candidateIds = collect($battles)
            ->pluck('id')
            ->merge(
                Battle::query()
                    ->whereNull('events_synced_at')
                    ->where('start_time', '>=', now()->subDays(3))
                    ->pluck('id')
            )
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $completedIds = Battle::query()
            ->whereIn('id', $candidateIds)
            ->whereNotNull('events_synced_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $jobs = [];
        foreach ($candidateIds as $id) {
            if (! $force && in_array($id, $completedIds, true)) {
                $this->line("⏩ Batalla $id ya está sincronizada, omitiendo (usa --force para reprocesar).");

                continue;
            }
            $jobs[] = new ProcessBattle($id);
        }

        if (empty($jobs)) {
            $this->info('✅ Todas las batallas ya están sincronizadas.');

            return Command::SUCCESS;
        }

        $this->info('⏳ Encolando '.count($jobs).' trabajos...');

        // allowFailures evita que un fallo puntual cancele el resto del lote.
        Bus::batch($jobs)->allowFailures()->dispatch();

        $this->info('✅ Los trabajos han sido encolados. Ejecuta "php artisan queue:work" para procesarlos.');

        return Command::SUCCESS;
    }
}
