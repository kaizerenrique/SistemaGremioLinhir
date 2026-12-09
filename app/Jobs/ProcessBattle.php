<?php

namespace App\Jobs;

use App\Models\Alliance;
use App\Models\Battle;
use App\Models\BattleParticipant;
use App\Models\Guild;
use App\Services\Albion\AlbionApiClient;
use App\Services\Albion\KillEventSyncService;
use App\Traits\RegistraGremios;
use Carbon\Carbon;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class ProcessBattle implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, RegistraGremios, SerializesModels;

    public $tries = 3;

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    protected $battleId;

    public function __construct($battleId)
    {
        $this->battleId = $battleId;
    }

    public function handle()
    {
        $battleId = $this->battleId;
        $client = app(AlbionApiClient::class);
        $syncService = app(KillEventSyncService::class);

        // 1. Obtener detalle de la batalla
        $data = $client->get("battles/{$battleId}");
        if (! is_array($data) || empty($data['id'])) {
            throw new RuntimeException("No se pudo obtener el detalle de la batalla {$battleId}.");
        }

        $this->storeBattle($data);

        // 2. Obtener eventos de la batalla (kills)
        $offset = 0;
        $limit = 51;
        $chunk = [];
        $events = [];
        do {
            $chunk = $client->get("events/battle/{$battleId}", [
                'offset' => $offset,
                'limit' => $limit,
            ]);

            if (! is_array($chunk) || ! array_is_list($chunk)) {
                throw new RuntimeException("La API devolvió eventos inválidos para la batalla {$battleId}.");
            }

            $events = array_merge($events, $chunk);
            $offset += $limit;
        } while (count($chunk) === $limit);

        // 3. Guardar eventos
        foreach ($events as $event) {
            $syncService->store($event, (int) $battleId);
        }

        Battle::whereKey($battleId)->update(['events_synced_at' => now()]);
    }

    private function storeBattle(array $data)
    {
        // 1. Registrar alianzas y gremios desde la lista principal
        foreach ($data['alliances'] ?? [] as $id => $allianceData) {
            Alliance::updateOrCreate(['id' => $id], ['name' => $allianceData['name']]);
        }
        foreach ($data['guilds'] ?? [] as $id => $guildData) {
            Guild::updateOrCreate(
                ['id' => $id],
                [
                    'name' => $guildData['name'],
                    'alliance_id' => $guildData['allianceId'] ?: null,
                ]
            );
        }

        // 2. Registrar gremios de los jugadores que puedan no estar en la lista principal
        foreach ($data['players'] ?? [] as $playerId => $playerData) {
            if (! empty($playerData['guildId'])) {
                $this->registrarGremio(
                    $playerData['guildId'],
                    $playerData['guildName'] ?? 'Desconocido',
                    $playerData['allianceId'] ?? null,
                    $playerData['allianceName'] ?? null
                );
            }
        }

        // 3. Guardar batalla
        Battle::updateOrCreate(
            ['id' => $data['id']],
            [
                'start_time' => Carbon::parse($data['startTime']),
                'end_time' => Carbon::parse($data['endTime']),
                'timeout' => Carbon::parse($data['timeout']),
                'total_fame' => $data['totalFame'],
                'total_kills' => $data['totalKills'],
                'cluster_name' => $data['clusterName'] ?? null,
                'events_synced_at' => null,
            ]
        );

        // 4. Guardar participantes (jugadores)
        foreach ($data['players'] ?? [] as $playerId => $playerData) {
            BattleParticipant::updateOrCreate(
                [
                    'battle_id' => $data['id'],
                    'player_id' => $playerId,
                ],
                [
                    'player_name' => $playerData['name'],
                    'guild_id' => $playerData['guildId'] ?: null,
                    'alliance_id' => $playerData['allianceId'] ?: null,
                    'kills' => $playerData['kills'],
                    'deaths' => $playerData['deaths'],
                    'kill_fame' => $playerData['killFame'],
                ]
            );
        }
    }
}
