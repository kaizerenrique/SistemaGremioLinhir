<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Battles\AllianceWarAnalysis;
use App\Models\Alliance;
use App\Models\Battle;
use App\Models\BattleParticipant;
use App\Models\Guild;
use App\Models\KillEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AllianceWarAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.linhir_gremio_id' => 'linhir-guild',
            'app.hrl_alliance_id' => 'hrl-alliance',
        ]);

        Alliance::create(['id' => 'hrl-alliance', 'name' => 'Hispanic Republic of Linhir']);
        Alliance::create(['id' => 'enemy-alliance', 'name' => 'Northern Coalition']);

        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir', 'alliance_id' => 'hrl-alliance']);
        Guild::create(['id' => 'broncoli-guild', 'name' => 'Broncoli', 'alliance_id' => 'hrl-alliance']);
        Guild::create(['id' => 'enemy-guild', 'name' => 'Enemy Guild', 'alliance_id' => 'enemy-alliance']);
        Guild::create(['id' => 'third-guild', 'name' => 'Third Party', 'alliance_id' => null]);
    }

    public function test_it_aggregates_alliance_head_to_head_and_excludes_third_parties(): void
    {
        $battleOne = $this->createBattle(900001, '2026-12-09 20:00:00');
        $battleTwo = $this->createBattle(900002, '2026-12-09 22:00:00');

        $this->addParticipant(900001, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance');
        $this->addParticipant(900001, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance');

        $this->addParticipant(900002, 'hrl-two', 'HRL Two', 'broncoli-guild', 'hrl-alliance');
        $this->addParticipant(900002, 'enemy-two', 'Enemy Two', 'enemy-guild', 'enemy-alliance');

        $this->addKill(1, 900001, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 100);
        $this->addKill(2, 900002, 'hrl-two', 'HRL Two', 'broncoli-guild', 'hrl-alliance', 'enemy-two', 'Enemy Two', 'enemy-guild', 'enemy-alliance', 250);
        $this->addKill(3, 900001, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 80);

        // Terceros y eventos fuera de batalla no deben entrar al H2H.
        $this->addKill(4, 900001, 'third-one', 'Third One', 'third-guild', null, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 999);
        $this->addKill(5, null, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 999);

        // Batalla fuera del rango de fechas.
        $this->createBattle(900003, '2026-11-01 20:00:00');
        $this->addParticipant(900003, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance');
        $this->addParticipant(900003, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance');
        $this->addKill(6, 900003, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 999);

        Livewire::test(AllianceWarAnalysis::class)
            ->set('enemyAllianceId', 'enemy-alliance')
            ->set('startDate', '2026-12-01')
            ->set('endDate', '2026-12-10')
            ->call('analyze')
            ->assertSet('scoreboard.our_kills', 2)
            ->assertSet('scoreboard.enemy_kills', 1)
            ->assertSet('scoreboard.our_fame', 350)
            ->assertSet('scoreboard.enemy_fame', 80)
            ->assertSet('battleIds', [$battleTwo->id, $battleOne->id])
            ->assertSet('battleStats.900001.our_kills', 1)
            ->assertSet('battleStats.900001.enemy_kills', 1)
            ->assertSet('battleStats.900002.our_kills', 1)
            ->assertSet('battleStats.900002.enemy_kills', 0)
            ->assertSee('Hispanic Republic of Linhir')
            ->assertSee('Northern Coalition')
            ->assertSee('HRL One')
            ->assertSee('HRL Two')
            ->assertSee('Broncoli')
            ->assertSee('Enemy Guild')
            ->assertDontSee('Third Party');
    }

    public function test_it_can_limit_the_analysis_to_one_guild_of_the_alliance(): void
    {
        $this->createBattle(900001, '2026-12-09 20:00:00');
        $this->createBattle(900002, '2026-12-09 22:00:00');

        $this->addParticipant(900001, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance');
        $this->addParticipant(900001, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance');

        $this->addParticipant(900002, 'hrl-two', 'HRL Two', 'broncoli-guild', 'hrl-alliance');
        $this->addParticipant(900002, 'enemy-two', 'Enemy Two', 'enemy-guild', 'enemy-alliance');

        $this->addKill(1, 900001, 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 100);
        $this->addKill(2, 900002, 'hrl-two', 'HRL Two', 'broncoli-guild', 'hrl-alliance', 'enemy-two', 'Enemy Two', 'enemy-guild', 'enemy-alliance', 250);
        $this->addKill(3, 900001, 'enemy-one', 'Enemy One', 'enemy-guild', 'enemy-alliance', 'hrl-one', 'HRL One', 'linhir-guild', 'hrl-alliance', 80);

        Livewire::test(AllianceWarAnalysis::class)
            ->set('enemyAllianceId', 'enemy-alliance')
            ->set('startDate', '2026-12-01')
            ->set('endDate', '2026-12-10')
            ->call('analyze')
            ->set('guildFilter', 'our:broncoli-guild')
            ->assertSet('scoreboard.our_kills', 1)
            ->assertSet('scoreboard.enemy_kills', 0)
            ->assertSet('battleIds', [900002])
            ->assertSet('ourSideLabel', 'Broncoli')
            ->assertSee('Broncoli')
            ->assertDontSee('HRL One');
    }

    public function test_it_reports_when_there_are_no_battles_between_the_alliances(): void
    {
        Livewire::test('modulo.battles.alliance-war-analysis')
            ->set('enemyAllianceId', 'enemy-alliance')
            ->set('startDate', '2026-01-01')
            ->set('endDate', '2026-01-02')
            ->call('analyze')
            ->assertSet('isAnalyzed', true)
            ->assertSet('battleIds', [])
            ->assertSee('No hubo enfrentamientos');
    }

    public function test_alliance_battle_sync_queries_every_guild_and_deduplicates_battles(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/alliances/hrl-alliance')) {
                return Http::response([
                    'AllianceId' => 'hrl-alliance',
                    'AllianceName' => 'Hispanic Republic of Linhir',
                    'Guilds' => [
                        ['Id' => 'guild-a', 'Name' => 'Guild A'],
                        ['Id' => 'guild-b', 'Name' => 'Guild B'],
                    ],
                ]);
            }

            if (str_contains($request->url(), 'guildId=guild-a')) {
                return Http::response([['id' => 1001], ['id' => 1002]]);
            }

            if (str_contains($request->url(), 'guildId=guild-b')) {
                return Http::response([['id' => 1002], ['id' => 1003]]);
            }

            return Http::response([], 404);
        });

        Bus::fake();

        $this->artisan('app:sync-alliance-battles')
            ->assertSuccessful();

        Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 3);
    }

    private function createBattle(int $id, string $startTime): Battle
    {
        return Battle::create([
            'id' => $id,
            'start_time' => $startTime,
            'end_time' => $startTime,
            'timeout' => $startTime,
            'total_fame' => 1000,
            'total_kills' => 10,
            'cluster_name' => 'Caerleon',
        ]);
    }

    private function addParticipant(int $battleId, string $playerId, string $name, ?string $guildId, ?string $allianceId): void
    {
        BattleParticipant::create([
            'battle_id' => $battleId,
            'player_id' => $playerId,
            'player_name' => $name,
            'guild_id' => $guildId,
            'alliance_id' => $allianceId,
            'kills' => 0,
            'deaths' => 0,
            'kill_fame' => 0,
            'average_item_power' => 1000,
            'damage_done' => 0,
            'support_healing_done' => 0,
        ]);
    }

    private function addKill(
        int $eventId,
        ?int $battleId,
        string $killerId,
        string $killerName,
        ?string $killerGuild,
        ?string $killerAlliance,
        string $victimId,
        string $victimName,
        ?string $victimGuild,
        ?string $victimAlliance,
        int $fame
    ): void {
        KillEvent::create([
            'id' => $eventId,
            'battle_id' => $battleId,
            'timestamp' => '2026-12-09 20:10:00',
            'killer_id' => $killerId,
            'killer_name' => $killerName,
            'killer_guild_id' => $killerGuild,
            'killer_alliance_id' => $killerAlliance,
            'killer_avg_ip' => 1200,
            'killer_kill_fame' => $fame,
            'victim_id' => $victimId,
            'victim_name' => $victimName,
            'victim_guild_id' => $victimGuild,
            'victim_alliance_id' => $victimAlliance,
            'victim_avg_ip' => 1000,
            'number_of_participants' => 10,
            'group_member_count' => 5,
            'kill_area' => 'Caerleon',
        ]);
    }
}
