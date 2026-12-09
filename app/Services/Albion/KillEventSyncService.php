<?php

namespace App\Services\Albion;

use App\Models\Battle;
use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Traits\RegistraGremios;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Normaliza un evento de muerte de Albion (batalla o enfrentamiento) y guarda
 * el equipo de asesino y víctima.
 *
 * El equipo se cataloga a partir del uniqueName del ítem, sin consultar la API
 * de ítems: esas consultas eran la principal causa del rate limit.
 */
class KillEventSyncService
{
    use RegistraGremios;

    public function store(array $event, ?int $battleId = null): ?KillEvent
    {
        if (empty($event['EventId']) || ! is_array($event['Killer'] ?? null) || ! is_array($event['Victim'] ?? null)) {
            return null;
        }

        $killer = $event['Killer'];
        $victim = $event['Victim'];

        $this->registerParticipantGuild($killer);
        $this->registerParticipantGuild($victim);

        $killEvent = KillEvent::updateOrCreate(
            ['id' => $event['EventId']],
            [
                'battle_id' => $battleId,
                'timestamp' => ! empty($event['TimeStamp']) ? Carbon::parse($event['TimeStamp']) : now(),
                'killer_id' => $killer['Id'],
                'killer_name' => $killer['Name'],
                'killer_guild_id' => $killer['GuildId'] ?: null,
                'killer_alliance_id' => $killer['AllianceId'] ?: null,
                'killer_avg_ip' => $killer['AverageItemPower'] ?? 0,
                'killer_kill_fame' => $killer['KillFame'] ?? 0,
                'victim_id' => $victim['Id'],
                'victim_name' => $victim['Name'],
                'victim_guild_id' => $victim['GuildId'] ?: null,
                'victim_alliance_id' => $victim['AllianceId'] ?: null,
                'victim_avg_ip' => $victim['AverageItemPower'] ?? 0,
                'number_of_participants' => $event['numberOfParticipants'] ?? 0,
                'group_member_count' => $event['groupMemberCount'] ?? 0,
                'kill_area' => $event['KillArea'] ?? null,
            ]
        );

        if (is_array($killer['Equipment'] ?? null)) {
            $this->syncEquipment($killEvent->id, 'killer', $killer['Equipment']);
        }

        if (is_array($victim['Equipment'] ?? null)) {
            $this->syncEquipment($killEvent->id, 'victim', $victim['Equipment']);
        }

        return $killEvent;
    }

    /**
     * Devuelve el ID de batalla solo si esa batalla ya existe en la base.
     * Para enfrentamientos sin batalla, el valor queda nulo.
     */
    public function battleIdIfKnown(mixed $battleId): ?int
    {
        if (! $battleId) {
            return null;
        }

        $knownId = Battle::query()->whereKey($battleId)->value('id');

        return $knownId !== null ? (int) $knownId : null;
    }

    private function registerParticipantGuild(array $participant): void
    {
        if (empty($participant['GuildId'])) {
            return;
        }

        $this->registrarGremio(
            $participant['GuildId'],
            $participant['GuildName'] ?? 'Desconocido',
            $participant['AllianceId'] ?? null,
            $participant['AllianceName'] ?? null
        );
    }

    private function syncEquipment(int $killEventId, string $role, array $equipment): void
    {
        $rows = [];

        foreach ($equipment as $slot => $itemData) {
            if (! is_array($itemData) || empty($itemData['Type'])) {
                continue;
            }

            $uniqueName = $itemData['Type'];
            $this->ensureItemExists($uniqueName);

            $rows[] = [
                'kill_event_id' => $killEventId,
                'player_role' => $role,
                'slot' => $slot,
                'item_type' => $uniqueName,
                'count' => $itemData['Count'] ?? 1,
                'quality' => $itemData['Quality'] ?? 0,
            ];
        }

        DB::transaction(function () use ($killEventId, $role, $rows) {
            KillEventEquipment::query()
                ->where('kill_event_id', $killEventId)
                ->where('player_role', $role)
                ->delete();

            foreach ($rows as $row) {
                KillEventEquipment::create($row);
            }
        });
    }

    private function ensureItemExists(string $uniqueName): void
    {
        if (Item::query()->whereKey($uniqueName)->exists()) {
            return;
        }

        $tier = preg_match('/^T(\d+)/', $uniqueName, $matches) ? (int) $matches[1] : null;
        $enchantment = preg_match('/@(\d+)$/', $uniqueName, $matches) ? (int) $matches[1] : 0;

        Item::create([
            'unique_name' => $uniqueName,
            'item_type' => $this->deriveItemType($uniqueName),
            'tier' => $tier,
            'enchantment_level' => $enchantment,
            'sprite_name' => $uniqueName,
            'last_updated' => now(),
        ]);
    }

    private function deriveItemType(string $uniqueName): ?string
    {
        return match (true) {
            str_contains($uniqueName, '_HEAD_') => 'Head',
            str_contains($uniqueName, '_ARMOR_') => 'Armor',
            str_contains($uniqueName, '_SHOES_') => 'Shoes',
            str_contains($uniqueName, '_CAPE') => 'Cape',
            str_contains($uniqueName, '_BAG') => 'Bag',
            str_contains($uniqueName, '_MOUNT_') => 'Mount',
            str_contains($uniqueName, 'POTION') => 'Potion',
            str_contains($uniqueName, '_MEAL_') => 'Food',
            str_contains($uniqueName, '2H_') => 'MainHand',
            str_contains($uniqueName, '_MAIN_') => 'MainHand',
            str_contains($uniqueName, '_OFF_') => 'OffHand',
            default => null,
        };
    }
}
