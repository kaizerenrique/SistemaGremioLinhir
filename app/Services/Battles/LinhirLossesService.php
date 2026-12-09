<?php

namespace App\Services\Battles;

use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Services\Albion\ItemMetadata;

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

    /**
     * @param  array<int, int|string>  $battleIds
     * @return array{players: array<int, array<string, mixed>>, totals: array<string, int>}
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

        $catalog = Item::query()
            ->whereIn('unique_name', $equipment->pluck('item_type')->unique()->all())
            ->get()
            ->keyBy('unique_name');

        $players = $deaths->map(function ($death) use ($equipment, $catalog) {
            return [
                'victim_id' => $death->victim_id,
                'name' => $death->victim_name,
                'deaths' => (int) $death->deaths,
                'battles' => $this->parseBattles($death->battles),
                'items' => $this->itemsForPlayer($death->victim_id, $equipment, $catalog),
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
     * @return array<int, array<string, mixed>>
     */
    private function itemsForPlayer(mixed $victimId, $equipment, $catalog): array
    {
        $items = [];

        foreach ($equipment->where('victim_id', $victimId) as $row) {
            $item = $catalog->get($row->item_type);
            $type = $item?->item_type ?? ItemMetadata::itemType($row->item_type);
            $tier = $item?->tier;
            $enchantment = (int) ($item?->enchantment_level ?? 0);

            $items[] = [
                'item_type' => $row->item_type,
                'name' => $item?->display_name ?? $row->item_type,
                'label' => ($tier !== null ? 'T'.$tier : '')
                    .($enchantment > 0 ? '.'.$enchantment : ''),
                'count' => (int) $row->total,
                'image' => $item?->image_url,
                'tier' => $tier,
                'type' => $type,
            ];
        }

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
     * @return array{players: array<int, array<string, mixed>>, totals: array<string, int>}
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
            ],
        ];
    }
}
