<?php

namespace App\Livewire\Modulo\Battles;

use App\Models\Alliance;
use App\Models\Battle;
use App\Models\BattleParticipant;
use App\Models\Guild;
use App\Models\KillEvent;
use App\Services\Albion\AllianceLookupService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class AllianceWarAnalysis extends Component
{
    public string $startDate = '';

    public string $endDate = '';

    public string $enemyAllianceId = '';

    /** Valor con formato "lado:guildId" (our|enemy) para filtrar un solo gremio. */
    public string $guildFilter = '';

    public ?string $ourAllianceId = null;

    public string $ourAllianceName = 'HRL';

    public ?string $enemyAllianceName = null;

    public string $ourSideLabel = 'HRL';

    public string $enemySideLabel = 'Enemigo';

    public bool $isAnalyzed = false;

    public ?string $configError = null;

    /** @var Collection<int, Battle>|array */
    public $battles = [];

    /** @var array<int, int> */
    public array $battleIds = [];

    /** @var array{our: array<int, array{id: string, name: string}>, enemy: array<int, array{id: string, name: string}>} */
    public array $guildGroups = ['our' => [], 'enemy' => []];

    /** @var array<string, int|float> */
    public array $scoreboard = [
        'our_kills' => 0,
        'enemy_kills' => 0,
        'our_fame' => 0,
        'enemy_fame' => 0,
        'our_avg_ip' => 0,
        'enemy_avg_ip' => 0,
    ];

    /** @var Collection<int, mixed>|array */
    public $topOurKillers = [];

    /** @var Collection<int, mixed>|array */
    public $topEnemyKillers = [];

    /** @var Collection<int, mixed>|array */
    public $topOurVictims = [];

    /** @var Collection<int, mixed>|array */
    public $topEnemyVictims = [];

    /** @var array<int, array<string, mixed>> */
    public array $ourGuildSummary = [];

    /** @var array<int, array<string, mixed>> */
    public array $enemyGuildSummary = [];

    /** @var array<int, array{our_kills: int, enemy_kills: int}> */
    public array $battleStats = [];

    public function mount(): void
    {
        $this->ourAllianceId = $this->resolveOurAllianceId();
        $this->ourAllianceName = $this->resolveOurAllianceName();
        $this->ourSideLabel = $this->ourAllianceName;

        $this->startDate = now()->subDays(7)->format('Y-m-d');
        $this->endDate = now()->format('Y-m-d');
    }

    public function updatedEnemyAllianceId(): void
    {
        $this->guildFilter = '';
    }

    public function updatedStartDate(): void
    {
        $this->guildFilter = '';
    }

    public function updatedEndDate(): void
    {
        $this->guildFilter = '';
    }

    public function updatedGuildFilter(): void
    {
        if ($this->isAnalyzed) {
            $this->analyze();
        }
    }

    public function analyze(): void
    {
        $this->validate([
            'startDate' => 'required|date',
            'endDate' => 'required|date|after_or_equal:startDate',
            'enemyAllianceId' => 'required|string|exists:alliances,id',
        ], [
            'endDate.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
            'enemyAllianceId.required' => 'Selecciona una alianza enemiga.',
            'enemyAllianceId.exists' => 'La alianza seleccionada no existe.',
        ]);

        $this->resetAnalysis();
        $this->isAnalyzed = true;

        if (! $this->ourAllianceId) {
            $this->configError = 'No se pudo determinar la alianza de Linhir. Configura HRL_ALLIANCE_ID en el .env.';

            return;
        }

        $this->configError = null;

        $enemy = Alliance::find($this->enemyAllianceId);

        if (! $enemy) {
            return;
        }

        $this->enemyAllianceName = $enemy->name ?: $enemy->id;
        $this->enemySideLabel = $this->enemyAllianceName;

        $baseQuery = Battle::query()
            ->whereBetween('start_time', [
                $this->startDate.' 00:00:00',
                $this->endDate.' 23:59:59',
            ])
            ->whereHas('participants', fn ($q) => $q->where('alliance_id', $this->ourAllianceId))
            ->whereHas('participants', fn ($q) => $q->where('alliance_id', $this->enemyAllianceId));

        $baseBattleIds = (clone $baseQuery)->pluck('id')->all();

        $this->guildGroups = $this->buildGuildGroups($baseBattleIds);

        [$ourGuild, $enemyGuild] = $this->resolveGuildFilter();

        $this->applySideLabels($ourGuild, $enemyGuild);

        $battlesQuery = clone $baseQuery;

        if ($ourGuild) {
            $battlesQuery->whereHas('participants', fn ($q) => $q
                ->where('alliance_id', $this->ourAllianceId)
                ->where('guild_id', $ourGuild));
        }

        if ($enemyGuild) {
            $battlesQuery->whereHas('participants', fn ($q) => $q
                ->where('alliance_id', $this->enemyAllianceId)
                ->where('guild_id', $enemyGuild));
        }

        $this->battles = $battlesQuery->orderByDesc('start_time')->get();
        $this->battleIds = $this->battles->pluck('id')->all();

        if ($this->battleIds === []) {
            return;
        }

        $this->calculateScoreboard($ourGuild, $enemyGuild);
        $this->calculateTops($ourGuild, $enemyGuild);
        $this->calculateBattleStats($ourGuild, $enemyGuild);

        $this->ourGuildSummary = $this->buildGuildSummary($this->battleIds, 'our', $ourGuild, $enemyGuild);
        $this->enemyGuildSummary = $this->buildGuildSummary($this->battleIds, 'enemy', $ourGuild, $enemyGuild);
    }

    public function render()
    {
        $alliances = Alliance::query()
            ->when($this->ourAllianceId, fn ($q) => $q->where('id', '!=', $this->ourAllianceId))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.modulo.battles.alliance-war-analysis', [
            'alliances' => $alliances,
        ]);
    }

    private function resolveOurAllianceId(): ?string
    {
        $configured = trim((string) config('app.hrl_alliance_id'));

        if ($configured !== '') {
            return $configured;
        }

        $linhirGuildId = trim((string) config('app.linhir_gremio_id'));

        if ($linhirGuildId !== '') {
            $fromGuild = Guild::whereKey($linhirGuildId)->value('alliance_id');

            if (! empty($fromGuild)) {
                return $fromGuild;
            }
        }

        try {
            $hrl = app(AllianceLookupService::class)->findHrl();
        } catch (\Throwable $e) {
            $hrl = null;
        }

        return $hrl['id'] ?? null;
    }

    private function resolveOurAllianceName(): string
    {
        if (! $this->ourAllianceId) {
            return 'HRL';
        }

        $name = Alliance::whereKey($this->ourAllianceId)->value('name');

        return $name ?: 'HRL';
    }

    private function resetAnalysis(): void
    {
        $this->battles = collect();
        $this->battleIds = [];
        $this->guildGroups = ['our' => [], 'enemy' => []];
        $this->scoreboard = [
            'our_kills' => 0,
            'enemy_kills' => 0,
            'our_fame' => 0,
            'enemy_fame' => 0,
            'our_avg_ip' => 0,
            'enemy_avg_ip' => 0,
        ];
        $this->topOurKillers = collect();
        $this->topEnemyKillers = collect();
        $this->topOurVictims = collect();
        $this->topEnemyVictims = collect();
        $this->ourGuildSummary = [];
        $this->enemyGuildSummary = [];
        $this->battleStats = [];
        $this->ourSideLabel = $this->ourAllianceName;
        $this->enemySideLabel = $this->enemyAllianceName ?: 'Enemigo';
    }

    /**
     * @param  array<int, int>  $battleIds
     * @return array{our: array<int, array{id: string, name: string}>, enemy: array<int, array{id: string, name: string}>}
     */
    private function buildGuildGroups(array $battleIds): array
    {
        $groups = ['our' => [], 'enemy' => []];

        if ($battleIds === [] || ! $this->ourAllianceId || ! $this->enemyAllianceId) {
            return $groups;
        }

        $rows = BattleParticipant::query()
            ->whereIn('battle_id', $battleIds)
            ->whereNotNull('guild_id')
            ->whereIn('alliance_id', [$this->ourAllianceId, $this->enemyAllianceId])
            ->select('alliance_id', 'guild_id')
            ->distinct()
            ->get();

        $names = Guild::query()
            ->whereIn('id', $rows->pluck('guild_id')->unique()->all())
            ->pluck('name', 'id');

        foreach ($rows as $row) {
            $side = $row->alliance_id === $this->ourAllianceId ? 'our' : 'enemy';

            $groups[$side][] = [
                'id' => (string) $row->guild_id,
                'name' => (string) ($names[$row->guild_id] ?? $row->guild_id),
            ];
        }

        foreach (['our', 'enemy'] as $side) {
            usort($groups[$side], fn ($a, $b) => strcmp($a['name'], $b['name']));
        }

        return $groups;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveGuildFilter(): array
    {
        if ($this->guildFilter === '' || ! str_contains($this->guildFilter, ':')) {
            $this->guildFilter = '';

            return [null, null];
        }

        [$side, $guildId] = explode(':', $this->guildFilter, 2);

        $options = $this->guildGroups[$side] ?? [];
        $exists = collect($options)->contains(fn ($guild) => $guild['id'] === $guildId);

        if (! $exists) {
            $this->guildFilter = '';

            return [null, null];
        }

        return $side === 'our' ? [$guildId, null] : [null, $guildId];
    }

    private function applySideLabels(?string $ourGuild, ?string $enemyGuild): void
    {
        $this->ourSideLabel = $ourGuild
            ? $this->guildName($this->guildGroups['our'], $ourGuild)
            : $this->ourAllianceName;

        $this->enemySideLabel = $enemyGuild
            ? $this->guildName($this->guildGroups['enemy'], $enemyGuild)
            : ($this->enemyAllianceName ?: 'Enemigo');
    }

    /**
     * @param  array<int, array{id: string, name: string}>  $guilds
     */
    private function guildName(array $guilds, string $guildId): string
    {
        foreach ($guilds as $guild) {
            if ($guild['id'] === $guildId) {
                return $guild['name'];
            }
        }

        return $guildId;
    }

    private function h2hKillEvents(array $battleIds, ?string $ourGuild, ?string $enemyGuild): Builder
    {
        return KillEvent::query()
            ->whereIn('battle_id', $battleIds)
            ->where(function ($query) use ($ourGuild, $enemyGuild) {
                $query->where(function ($sub) use ($ourGuild, $enemyGuild) {
                    $sub->where('killer_alliance_id', $this->ourAllianceId)
                        ->where('victim_alliance_id', $this->enemyAllianceId);

                    if ($ourGuild) {
                        $sub->where('killer_guild_id', $ourGuild);
                    }

                    if ($enemyGuild) {
                        $sub->where('victim_guild_id', $enemyGuild);
                    }
                })->orWhere(function ($sub) use ($ourGuild, $enemyGuild) {
                    $sub->where('killer_alliance_id', $this->enemyAllianceId)
                        ->where('victim_alliance_id', $this->ourAllianceId);

                    if ($enemyGuild) {
                        $sub->where('killer_guild_id', $enemyGuild);
                    }

                    if ($ourGuild) {
                        $sub->where('victim_guild_id', $ourGuild);
                    }
                });
            });
    }

    private function calculateScoreboard(?string $ourGuild, ?string $enemyGuild): void
    {
        $stats = $this->h2hKillEvents($this->battleIds, $ourGuild, $enemyGuild)
            ->selectRaw('
                SUM(CASE WHEN killer_alliance_id = ? THEN 1 ELSE 0 END) as our_kills,
                SUM(CASE WHEN killer_alliance_id = ? THEN 1 ELSE 0 END) as enemy_kills,
                SUM(CASE WHEN killer_alliance_id = ? THEN killer_kill_fame ELSE 0 END) as our_fame,
                SUM(CASE WHEN killer_alliance_id = ? THEN killer_kill_fame ELSE 0 END) as enemy_fame,
                AVG(CASE WHEN killer_alliance_id = ? THEN killer_avg_ip ELSE NULL END) as our_avg_ip,
                AVG(CASE WHEN killer_alliance_id = ? THEN killer_avg_ip ELSE NULL END) as enemy_avg_ip
            ', [
                $this->ourAllianceId,
                $this->enemyAllianceId,
                $this->ourAllianceId,
                $this->enemyAllianceId,
                $this->ourAllianceId,
                $this->enemyAllianceId,
            ])
            ->first();

        $this->scoreboard = [
            'our_kills' => (int) ($stats->our_kills ?? 0),
            'enemy_kills' => (int) ($stats->enemy_kills ?? 0),
            'our_fame' => (int) ($stats->our_fame ?? 0),
            'enemy_fame' => (int) ($stats->enemy_fame ?? 0),
            'our_avg_ip' => round((float) ($stats->our_avg_ip ?? 0)),
            'enemy_avg_ip' => round((float) ($stats->enemy_avg_ip ?? 0)),
        ];
    }

    private function calculateTops(?string $ourGuild, ?string $enemyGuild): void
    {
        $this->topOurKillers = $this->killersQuery($this->ourAllianceId, $ourGuild, $enemyGuild)->get();
        $this->topEnemyKillers = $this->killersQuery($this->enemyAllianceId, $enemyGuild, $ourGuild)->get();
        $this->topOurVictims = $this->victimsQuery($this->ourAllianceId, $ourGuild, $enemyGuild)->get();
        $this->topEnemyVictims = $this->victimsQuery($this->enemyAllianceId, $enemyGuild, $ourGuild)->get();
    }

    private function killersQuery(string $sideAllianceId, ?string $sideGuild, ?string $otherGuild): Builder
    {
        [$ourGuild, $enemyGuild] = $this->filtersForSide($sideAllianceId, $sideGuild, $otherGuild);

        return $this->h2hKillEvents($this->battleIds, $ourGuild, $enemyGuild)
            ->where('killer_alliance_id', $sideAllianceId)
            ->leftJoin('guilds', 'kill_events.killer_guild_id', '=', 'guilds.id')
            ->selectRaw('
                kill_events.killer_name as player_name,
                kill_events.killer_id as player_id,
                MAX(guilds.name) as guild_name,
                COUNT(*) as total,
                SUM(kill_events.killer_kill_fame) as fame
            ')
            ->groupBy('kill_events.killer_id', 'kill_events.killer_name')
            ->orderByDesc('total')
            ->limit(10);
    }

    private function victimsQuery(string $sideAllianceId, ?string $sideGuild, ?string $otherGuild): Builder
    {
        [$ourGuild, $enemyGuild] = $this->filtersForSide($sideAllianceId, $sideGuild, $otherGuild);

        return $this->h2hKillEvents($this->battleIds, $ourGuild, $enemyGuild)
            ->where('victim_alliance_id', $sideAllianceId)
            ->leftJoin('guilds', 'kill_events.victim_guild_id', '=', 'guilds.id')
            ->selectRaw('
                kill_events.victim_name as player_name,
                kill_events.victim_id as player_id,
                MAX(guilds.name) as guild_name,
                COUNT(*) as total
            ')
            ->groupBy('kill_events.victim_id', 'kill_events.victim_name')
            ->orderByDesc('total')
            ->limit(10);
    }

    /**
     * Traduce el gremio de un lado al par de filtros {ourGuild, enemyGuild}.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function filtersForSide(string $sideAllianceId, ?string $sideGuild, ?string $otherGuild): array
    {
        $sideIsOur = $sideAllianceId === $this->ourAllianceId;

        return $sideIsOur
            ? [$sideGuild, $otherGuild]
            : [$otherGuild, $sideGuild];
    }

    private function calculateBattleStats(?string $ourGuild, ?string $enemyGuild): void
    {
        $rows = $this->h2hKillEvents($this->battleIds, $ourGuild, $enemyGuild)
            ->selectRaw('
                battle_id,
                SUM(CASE WHEN killer_alliance_id = ? THEN 1 ELSE 0 END) as our_kills,
                SUM(CASE WHEN killer_alliance_id = ? THEN 1 ELSE 0 END) as enemy_kills
            ', [$this->ourAllianceId, $this->enemyAllianceId])
            ->groupBy('battle_id')
            ->get();

        $this->battleStats = $rows
            ->mapWithKeys(fn ($row) => [
                (int) $row->battle_id => [
                    'our_kills' => (int) $row->our_kills,
                    'enemy_kills' => (int) $row->enemy_kills,
                ],
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildGuildSummary(array $battleIds, string $side, ?string $ourGuild, ?string $enemyGuild): array
    {
        $isOur = $side === 'our';
        $allianceId = $isOur ? $this->ourAllianceId : $this->enemyAllianceId;
        $otherAllianceId = $isOur ? $this->enemyAllianceId : $this->ourAllianceId;
        $ownGuildFilter = $isOur ? $ourGuild : $enemyGuild;
        $otherGuildFilter = $isOur ? $enemyGuild : $ourGuild;

        $kills = KillEvent::query()
            ->whereIn('battle_id', $battleIds)
            ->where('killer_alliance_id', $allianceId)
            ->where('victim_alliance_id', $otherAllianceId)
            ->when($ownGuildFilter, fn ($q) => $q->where('killer_guild_id', $ownGuildFilter))
            ->when($otherGuildFilter, fn ($q) => $q->where('victim_guild_id', $otherGuildFilter))
            ->selectRaw('killer_guild_id as guild_id, COUNT(*) as kills')
            ->groupBy('killer_guild_id')
            ->get()
            ->keyBy('guild_id');

        $deaths = KillEvent::query()
            ->whereIn('battle_id', $battleIds)
            ->where('victim_alliance_id', $allianceId)
            ->where('killer_alliance_id', $otherAllianceId)
            ->when($ownGuildFilter, fn ($q) => $q->where('victim_guild_id', $ownGuildFilter))
            ->when($otherGuildFilter, fn ($q) => $q->where('killer_guild_id', $otherGuildFilter))
            ->selectRaw('victim_guild_id as guild_id, COUNT(*) as deaths')
            ->groupBy('victim_guild_id')
            ->get()
            ->keyBy('guild_id');

        $players = $this->playersByGuild(
            $battleIds,
            $allianceId,
            $otherAllianceId,
            $ownGuildFilter,
            $otherGuildFilter
        );

        $guildIds = $kills->keys()
            ->merge($deaths->keys())
            ->merge($players->keys())
            ->filter()
            ->unique()
            ->values();

        $names = Guild::query()
            ->whereIn('id', $guildIds->all())
            ->pluck('name', 'id');

        $rows = [];

        foreach ($guildIds as $guildId) {
            $killCount = (int) ($kills[$guildId]->kills ?? 0);
            $deathCount = (int) ($deaths[$guildId]->deaths ?? 0);

            $rows[] = [
                'guild_id' => (string) $guildId,
                'guild_name' => (string) ($names[$guildId] ?? $guildId),
                'players' => (int) ($players[$guildId] ?? 0),
                'kills' => $killCount,
                'deaths' => $deathCount,
                'kd' => $deathCount > 0 ? round($killCount / $deathCount, 2) : $killCount,
            ];
        }

        usort($rows, fn ($a, $b) => $b['kills'] <=> $a['kills']);

        return $rows;
    }

    /**
     * Cuenta jugadores únicos (asesinos ∪ víctimas) por gremio en el H2H.
     */
    private function playersByGuild(
        array $battleIds,
        ?string $allianceId,
        ?string $otherAllianceId,
        ?string $ownGuildFilter,
        ?string $otherGuildFilter
    ): Collection {
        $killers = DB::table('kill_events')
            ->whereIn('battle_id', $battleIds)
            ->where('killer_alliance_id', $allianceId)
            ->where('victim_alliance_id', $otherAllianceId)
            ->when($ownGuildFilter, fn ($q) => $q->where('killer_guild_id', $ownGuildFilter))
            ->when($otherGuildFilter, fn ($q) => $q->where('victim_guild_id', $otherGuildFilter))
            ->selectRaw('killer_guild_id as guild_id, killer_id as player_id');

        $victims = DB::table('kill_events')
            ->whereIn('battle_id', $battleIds)
            ->where('victim_alliance_id', $allianceId)
            ->where('killer_alliance_id', $otherAllianceId)
            ->when($ownGuildFilter, fn ($q) => $q->where('victim_guild_id', $ownGuildFilter))
            ->when($otherGuildFilter, fn ($q) => $q->where('killer_guild_id', $otherGuildFilter))
            ->selectRaw('victim_guild_id as guild_id, victim_id as player_id');

        return DB::query()
            ->fromSub($killers->unionAll($victims), 'h2h_players')
            ->whereNotNull('guild_id')
            ->selectRaw('guild_id, COUNT(DISTINCT player_id) as players')
            ->groupBy('guild_id')
            ->pluck('players', 'guild_id');
    }
}
