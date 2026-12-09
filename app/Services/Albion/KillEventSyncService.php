<?php

namespace App\Services\Albion;

use App\Models\Battle;
use App\Models\BattleParticipant;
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

        if ($battleId !== null) {
            // Las víctimas y asesinos no siempre aparecen en Participants,
            // pero el evento sí trae su AverageItemPower.
            $this->mergeParticipant($battleId, $killer);
            $this->mergeParticipant($battleId, $victim);
            $this->syncParticipants($battleId, $event['Participants'] ?? null);
        }

        return $killEvent;
    }

    /**
     * Guarda IP, daño y curación de los participantes del evento.
     * Es la única fuente de esas métricas en el reporte de batalla.
     */
    private function syncParticipants(int $battleId, mixed $participants): void
    {
        if (! is_array($participants)) {
            return;
        }

        foreach ($participants as $participant) {
            if (! is_array($participant) || empty($participant['Id'])) {
                continue;
            }

            $this->registerParticipantGuild($participant);
            $this->mergeParticipant($battleId, $participant, withCombatStats: true);
        }
    }

    /**
     * Crea o actualiza un participante conservando el mayor valor de cada
     * métrica, para no borrar datos válidos con ceros de otros eventos.
     */
    private function mergeParticipant(int $battleId, array $player, bool $withCombatStats = false): void
    {
        if (empty($player['Id'])) {
            return;
        }

        $row = BattleParticipant::firstOrNew([
            'battle_id' => $battleId,
            'player_id' => $player['Id'],
        ]);

        $row->player_name = $player['Name'] ?? $row->player_name ?? 'Desconocido';
        $row->guild_id = ($player['GuildId'] ?? null) ?: $row->guild_id;
        $row->alliance_id = ($player['AllianceId'] ?? null) ?: $row->alliance_id;
        $row->average_item_power = max(
            (float) $row->average_item_power,
            (float) ($player['AverageItemPower'] ?? 0)
        );

        if ($withCombatStats) {
            $row->damage_done = max(
                (float) $row->damage_done,
                (float) ($player['DamageDone'] ?? 0)
            );
            $row->support_healing_done = max(
                (float) $row->support_healing_done,
                (float) ($player['SupportHealingDone'] ?? 0)
            );
        }

        $row->save();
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

            if ($rows !== []) {
                // El upsert con la llave única evita duplicados si dos procesos
                // sincronizan el mismo evento a la vez.
                KillEventEquipment::query()->upsert(
                    $rows,
                    ['kill_event_id', 'player_role', 'slot'],
                    ['item_type', 'count', 'quality']
                );
            }
        });
    }

    private function ensureItemExists(string $uniqueName): void
    {
        if (Item::query()->whereKey($uniqueName)->exists()) {
            return;
        }

        Item::create([
            'unique_name' => $uniqueName,
            'item_type' => ItemMetadata::itemType($uniqueName),
            'tier' => ItemMetadata::tier($uniqueName),
            'enchantment_level' => ItemMetadata::enchantment($uniqueName),
            'sprite_name' => $uniqueName,
            'last_updated' => now(),
        ]);
    }
}
