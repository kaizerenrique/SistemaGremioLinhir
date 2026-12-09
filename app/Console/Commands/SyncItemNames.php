<?php

namespace App\Console\Commands;

use App\Models\Item;
use App\Services\Albion\AlbionApiClient;
use App\Services\Albion\ItemMetadata;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Rellena los nombres localizados de los ítems que ya existen en la base.
 *
 * Se apoya en el catálogo público de Albion (una sola descarga cacheada) para
 * evitar cientos de peticiones y el rate limit de la API oficial. Los ítems
 * que no aparezcan en el catálogo se consultan a la API oficial con un límite
 * por ejecución.
 */
class SyncItemNames extends Command
{
    protected $signature = 'app:sync-item-names {--refresh} {--api-limit=50}';

    protected $description = 'Sincroniza los nombres en español de los ítems desde el catálogo de Albion.';

    private const DATASET_URL = 'https://raw.githubusercontent.com/ao-data/ao-bin-dumps/master/formatted/items.json';

    private const CACHE_PATH = 'albion/items.json';

    private const CACHE_TTL_HOURS = 168;

    public function handle(AlbionApiClient $client): int
    {
        $dataset = $this->loadDataset();

        if ($dataset === null) {
            $this->error('No se pudo leer el catálogo de ítems de Albion.');

            return Command::FAILURE;
        }

        $catalog = $this->buildCatalog($dataset);
        $existing = Item::query()->pluck('unique_name')->all();

        $rows = [];
        $missing = [];

        foreach ($existing as $uniqueName) {
            $localized = $catalog[strtoupper($uniqueName)] ?? null;

            if ($localized === null) {
                $missing[] = $uniqueName;

                continue;
            }

            $rows[] = [
                'unique_name' => $uniqueName,
                'localized_names' => json_encode($localized['names'], JSON_UNESCAPED_UNICODE),
                'localized_descriptions' => $localized['descriptions'] === null
                    ? null
                    : json_encode($localized['descriptions'], JSON_UNESCAPED_UNICODE),
                'last_updated' => now()->toDateTimeString(),
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Item::query()->upsert(
                $chunk,
                ['unique_name'],
                ['localized_names', 'localized_descriptions', 'last_updated']
            );
        }

        $this->info('✅ Nombres actualizados desde el catálogo: '.count($rows));

        $resolved = $this->resolveWithApi($client, $missing);

        if ($resolved !== null) {
            $this->info("✅ Nombres obtenidos desde la API oficial: {$resolved}");
        }

        $this->info('✅ Metadatos completados: '.$this->backfillMetadata());

        if ($missing !== []) {
            $this->line('ℹ️ Ítems sin traducción todavía: '.(count($missing) - (int) $resolved));
        }

        return Command::SUCCESS;
    }

    /**
     * @param  array<int, mixed>  $dataset
     * @return array<string, array{names: array<string, string>, descriptions: array<string, string>|null}>
     */
    private function buildCatalog(array $dataset): array
    {
        $catalog = [];

        foreach ($dataset as $row) {
            if (! is_array($row) || empty($row['UniqueName'])) {
                continue;
            }

            $names = $row['LocalizedNames'] ?? null;

            if (! is_array($names) || $names === []) {
                continue;
            }

            $descriptions = $row['LocalizedDescriptions'] ?? null;

            $catalog[strtoupper($row['UniqueName'])] = [
                'names' => $names,
                'descriptions' => is_array($descriptions) ? $descriptions : null,
            ];
        }

        return $catalog;
    }

    private function loadDataset(): ?array
    {
        $disk = Storage::disk('local');
        $stale = ! $disk->exists(self::CACHE_PATH)
            || $disk->lastModified(self::CACHE_PATH) < now()->subHours(self::CACHE_TTL_HOURS)->timestamp;

        if ($this->option('refresh') || $stale) {
            $response = Http::timeout(300)->get(self::DATASET_URL);

            if ($response->successful()) {
                $disk->put(self::CACHE_PATH, $response->body());
            } elseif (! $disk->exists(self::CACHE_PATH)) {
                return null;
            } else {
                $this->warn('No se pudo actualizar el catálogo; se usa la copia local.');
            }
        }

        $decoded = json_decode($disk->get(self::CACHE_PATH), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  string[]  $missing
     */
    private function resolveWithApi(AlbionApiClient $client, array $missing): ?int
    {
        $limit = max(0, (int) $this->option('api-limit'));
        $resolved = 0;

        foreach (array_slice($missing, 0, $limit) as $uniqueName) {
            $baseName = preg_replace('/@\d+$/', '', $uniqueName);

            try {
                $data = $client->get("items/{$baseName}/data");
            } catch (RuntimeException $exception) {
                $this->warn('Se detuvo la consulta a la API oficial: '.$exception->getMessage());

                return $resolved;
            }

            if (! is_array($data) || empty($data['localizedNames'])) {
                continue;
            }

            Item::query()->whereKey($uniqueName)->update([
                'localized_names' => $data['localizedNames'],
                'localized_descriptions' => $data['localizedDescriptions'] ?? null,
                'item_type' => $data['itemType'] ?? null,
                'tier' => $data['tier'] ?? null,
                'enchantment_level' => $data['enchantmentLevel'] ?? 0,
                'sprite_name' => $data['spriteName'] ?? null,
                'last_updated' => Carbon::now(),
            ]);

            $resolved++;
        }

        return $resolved;
    }

    /**
     * Completa tier, tipo y encantamiento desde el uniqueName cuando faltan.
     * Sin esto el reporte muestra "T" sin número en el equipo perdido.
     */
    private function backfillMetadata(): int
    {
        $updated = 0;

        Item::query()
            ->where(fn ($query) => $query->whereNull('tier')->orWhereNull('item_type'))
            ->chunkById(500, function ($items) use (&$updated) {
                foreach ($items as $item) {
                    $item->tier ??= ItemMetadata::tier($item->unique_name);
                    $item->item_type ??= ItemMetadata::itemType($item->unique_name);

                    $enchantment = ItemMetadata::enchantment($item->unique_name);
                    if ((int) $item->enchantment_level === 0 && $enchantment > 0) {
                        $item->enchantment_level = $enchantment;
                    }

                    if ($item->isDirty()) {
                        $item->save();
                        $updated++;
                    }
                }
            }, 'unique_name');

        return $updated;
    }
}
