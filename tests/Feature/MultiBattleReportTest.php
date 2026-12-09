<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Battles\MultiBattleShow;
use App\Models\Battle;
use App\Models\Guild;
use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MultiBattleReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.linhir_gremio_id' => 'linhir-guild']);
        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir']);
        Guild::create(['id' => 'other-guild', 'name' => 'Other']);
    }

    public function test_concatenated_report_shows_linhir_deaths_and_gear(): void
    {
        $this->createBattle(910001);
        $this->createBattle(910002);

        $item = Item::create([
            'unique_name' => 'T6_HEAD_PLATE_SET1@3',
            'item_type' => 'Head',
            'tier' => 6,
            'enchantment_level' => 3,
            'sprite_name' => 'T6_HEAD_PLATE_SET1',
            'localized_names' => ['ES-ES' => 'Casco de soldado del maestro'],
        ]);

        $this->createDeath(910101, 910001, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(910102, 910002, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(910103, 910001, 'player-two', 'Other Victim', 'other-guild', $item);

        Livewire::test(MultiBattleShow::class, ['ids' => '910001,910002'])
            ->assertSet('totals.linhir_deaths', 2)
            ->assertSet('totals.linhir_members', 1)
            ->assertSet('totals.linhir_battles', 2)
            ->assertSee('Equipamiento Perdido por Linhir')
            ->assertSee('Bajas de Linhir')
            ->assertSee('Player One')
            ->assertSee('2 muertes')
            ->assertSee('Casco de soldado del maestro')
            ->assertSee('T6.3')
            ->assertSee('x2')
            ->assertSee('#910001')
            ->assertSee('#910002')
            ->assertDontSee('Other Victim');
    }

    public function test_concatenated_report_without_linhir_deaths_shows_empty_state(): void
    {
        $this->createBattle(920001);
        $this->createBattle(920002);

        Livewire::test(MultiBattleShow::class, ['ids' => '920001,920002'])
            ->assertSet('totals.linhir_deaths', 0)
            ->assertSee('Equipamiento Perdido por Linhir')
            ->assertSee('Ningún miembro de Linhir perdió equipo en las batallas seleccionadas.');
    }

    private function createBattle(int $id): Battle
    {
        return Battle::create([
            'id' => $id,
            'start_time' => now()->subHours(2),
            'end_time' => now()->subHour(),
            'timeout' => now()->subHour(),
            'total_fame' => 1000,
            'total_kills' => 1,
            'events_synced_at' => now(),
        ]);
    }

    private function createDeath(
        int $eventId,
        int $battleId,
        string $victimId,
        string $victimName,
        string $guildId,
        Item $item
    ): KillEvent {
        $event = KillEvent::create([
            'id' => $eventId,
            'battle_id' => $battleId,
            'timestamp' => now()->subMinutes(30),
            'killer_id' => 'killer-'.$eventId,
            'killer_name' => 'Killer',
            'victim_id' => $victimId,
            'victim_name' => $victimName,
            'victim_guild_id' => $guildId,
        ]);

        KillEventEquipment::create([
            'kill_event_id' => $event->id,
            'player_role' => 'victim',
            'slot' => 'Head',
            'item_type' => $item->unique_name,
            'count' => 1,
            'quality' => 2,
        ]);

        return $event;
    }
}
