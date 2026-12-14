<?php

namespace App\Services\Battles;

use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Models\Personaje;
use App\Services\Albion\ItemMetadata;
use App\Services\Reequipment\ReequipmentValuationService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Calcula las muertes y el equipo perdido por miembros de Linhir en una o
 * varias batallas. Lo usan el detalle de batalla y el reporte multi-batalla.
 */
class LinhirLossesService
{
    private const TYPE_ORDER = [
        'MainHand' => 0,
        'OffHand' => 1,
        'Head' => 2,
        'Armor' => 3,
        'Shoes' => 4,
        'Cape' => 5,
        'Bag' => 6,
        'Mount' => 7,
        'Potion' => 8,
        'Food' => 9,
    ];

    public function __construct(private ReequipmentValuationService $valuationService) {}

    /**
     * @param  array<int, int|string>  $battleIds
     * @return array{players: array<int, array<string, mixed>>, totals: array<string, int|null>}
     */
    public function forBattles(array $battleIds): array
    {
        $battleIds = $this->normalizeIds($battleIds);
        $guildId = config('app.linhir_gremio_id');

        if ($battleIds === [] || ! is_string($guildId) || $guildId === '') {
            return $this->emptyResult();
        }

        $deaths = $this->deathSummary($battleIds, $guildId);
        $equipment = $this->equipmentSummary($battleIds, $guildId);
        $deathEvents = $this->deathEvents($battleIds, $guildId);
        $valuations = $this->valuationService->forEvents($deathEvents);
        $discordByVictim = $this->discordIdsByVictim($deaths, $guildId);

        $catalog = Item::query()
            ->whereIn('unique_name', $equipment->pluck('item_type')->unique()->all())
            ->get()
            ->keyBy('unique_name');

        $players = $deaths->map(function ($death) use ($equipment, $catalog, $deathEvents, $discordByVictim, $valuations) {
            $details = $this->deathDetails(
                $death->victim_id,
                $deathEvents,
                $catalog,
                $discordByVictim[$death->victim_id] ?? null,
                $valuations
            );

            return [
                'victim_id' => $death->victim_id,
                'name' => $death->victim_name,
                'deaths' => (int) $death->deaths,
                'battles' => $this->parseBattles($death->battles),
                'items' => $this->itemsForPlayer($death->victim_id, $equipment, $catalog),
                'estimated_value' => $this->sumValues(
                    array_map(fn (array $detail) => $detail['valuation']['total'] ?? null, $details)
                ),
                'deaths_detail' => $details,
            ];
        })->values()->all();

        usort($players, fn (array $a, array $b) => [-$a['deaths'], mb_strtolower($a['name'])]
            <=> [-$b['deaths'], mb_strtolower($b['name'])]);

        return [
            'players' => $players,
            'totals' => [
                'deaths' => array_sum(array_column($players, 'deaths')),
                'members' => count($players),
                'item_units' => (int) $equipment->sum(fn ($row) => (int) $row->total),
                'item_types' => $equipment->pluck('item_type')->unique()->count(),
                'battles_with_losses' => $deaths
                    ->flatMap(fn ($death) => $this->parseBattles($death->battles))
                    ->unique()
                    ->count(),
                'estimated_value' => $this->sumValues(
                    array_map(fn (array $player) => $player['estimated_value'] ?? null, $players)
                ),
            ],
        ];
    }

    /**
     * @param  array<int, int>  $battleIds
     */
    private function deathSummary(array $battleIds, string $guildId)
    {
        return KillEvent::query()
            ->whereIn('battle_id', $battleIds)
            ->where('victim_guild_id', $guildId)
            ->selectRaw(
                'victim_id, MAX(victim_name) as victim_name, COUNT(*) as deaths, '
                .'GROUP_CONCAT(DISTINCT battle_id) as battles'
            )
            ->groupBy('victim_id')
            ->get();
    }

    /**
     * @param  array<int, int>  $battleIds
     */
    private function equipmentSummary(array $battleIds, string $guildId)
    {
        return KillEventEquipment::query()
            ->join('kill_events', 'kill_events.id', '=', 'kill_event_equipment.kill_event_id')
            ->whereIn('kill_events.battle_id', $battleIds)
            ->where('kill_events.victim_guild_id', $guildId)
            ->where('kill_event_equipment.player_role', 'victim')
            ->selectRaw(
                'kill_events.victim_id, kill_event_equipment.item_type, '
                .'SUM(kill_event_equipment.count) as total'
            )
            ->groupBy('kill_events.victim_id', 'kill_event_equipment.item_type')
            ->get();
    }

    /**
     * @param  array<int, int>  $battleIds
     */
    private function deathEvents(array $battleIds, string $guildId): Collection
    {
        return KillEvent::query()
            ->whereIn('battle_id', $battleIds)
            ->where('victim_guild_id', $guildId)
            ->with(['victimEquipment.item', 'reequipmentRequest'])
            ->orderBy('timestamp')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    private function discordIdsByVictim(Collection $deaths, string $guildId): array
    {
        $victimIds = $deaths->pluck('victim_id')->filter()->unique()->values()->all();

        if ($victimIds === []) {
            return [];
        }

        return Personaje::query()
            ->whereIn('Id_albion', $victimIds)
            ->where('GuildId', $guildId)
            ->where('miembro', true)
            ->with(['user.authProviders'])
            ->get()
            ->mapWithKeys(function (Personaje $character) {
                $discordId = $character->discord_user_id
                    ?: $character->user?->authProviders
                        ->firstWhere('provider', 'discord')?->provider_id;

                return [$character->Id_albion => $discordId];
            })
            ->filter()
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $valuations
     * @return array<int, array<string, mixed>>
     */
    private function deathDetails(
        mixed $victimId,
        Collection $events,
        $catalog,
        ?string $discordId,
        array $valuations = []
    ): array {
        return $events
            ->where('victim_id', $victimId)
            ->map(function (KillEvent $event) use ($catalog, $discordId, $valuations) {
                $items = $event->victimEquipment
                    ->map(fn ($equipment) => $this->mapEquipmentItem(
                        $equipment->item_type,
                        (int) $equipment->count,
                        $catalog
                    ))
                    ->all();

                return [
                    'event_id' => (int) $event->id,
                    'battle_id' => $event->battle_id !== null ? (int) $event->battle_id : null,
                    'timestamp' => $event->timestamp?->toIso8601String(),
                    'timestamp_label' => $event->timestamp?->format('d/m/Y H:i'),
                    'kill_area' => $event->kill_area,
                    'request_status' => $event->reequipmentRequest?->status,
                    'discord_user_id' => $discordId,
                    'is_linked' => $discordId !== null,
                    'has_equipment' => $event->victimEquipment->isNotEmpty(),
                    'items' => $this->sortItems($items),
                    'valuation' => $valuations[$event->id] ?? null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function itemsForPlayer(mixed $victimId, $equipment, $catalog): array
    {
        $items = [];

        foreach ($equipment->where('victim_id', $victimId) as $row) {
            $items[] = $this->mapEquipmentItem($row->item_type, (int) $row->total, $catalog);
        }

        return $this->sortItems($items);
    }

    /**
     * @param  array<int, int|null>  $values
     */
    private function sumValues(array $values): ?int
    {
        $values = array_filter($values, fn ($value) => $value !== null);

        return $values === [] ? null : (int) array_sum($values);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEquipmentItem(string $itemType, int $count, $catalog): array
    {
        $item = $catalog->get($itemType);
        $type = $item?->item_type ?? ItemMetadata::itemType($itemType);
        $tier = $item?->tier;
        $enchantment = (int) ($item?->enchantment_level ?? 0);

        return [
            'item_type' => $itemType,
            'name' => $item?->display_name ?? $itemType,
            'label' => ($tier !== null ? 'T'.$tier : '')
                .($enchantment > 0 ? '.'.$enchantment : ''),
            'count' => $count,
            'image' => $item?->image_url,
            'tier' => $tier,
            'type' => $type,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function sortItems(array $items): array
    {
        usort($items, fn (array $a, array $b) => [$this->typeOrder($a['type']), $a['name']]
            <=> [$this->typeOrder($b['type']), $b['name']]);

        return $items;
    }

    private function typeOrder(?string $type): int
    {
        return self::TYPE_ORDER[$type] ?? 99;
    }

    /**
     * @return array<int, int>
     */
    private function parseBattles(?string $value): array
    {
        $battles = array_filter(array_map('intval', explode(',', (string) $value)));
        sort($battles);

        return array_values(array_unique($battles));
    }

    /**
     * @param  array<int, int|string>  $battleIds
     * @return array<int, int>
     */
    private function normalizeIds(array $battleIds): array
    {
        $ids = array_filter(array_map('intval', $battleIds), fn ($id) => $id > 0);

        return array_values(array_unique($ids));
    }

    /**
     * @return array{players: array<int, array<string, mixed>>, totals: array<string, int|null>}
     */
    private function emptyResult(): array
    {
        return [
            'players' => [],
            'totals' => [
                'deaths' => 0,
                'members' => 0,
                'item_units' => 0,
                'item_types' => 0,
                'battles_with_losses' => 0,
                'estimated_value' => null,
            ],
        ];
    }
}
