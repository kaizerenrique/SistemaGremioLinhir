<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Battles\BattleShow;
use App\Livewire\Modulo\Battles\MultiBattleShow;
use App\Models\AuthProvider;
use App\Models\Battle;
use App\Models\Guild;
use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Models\Personaje;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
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
            ->assertSee('Muerte #910101')
            ->assertSee('Muerte #910102')
            ->assertSee('Sin Discord vinculado')
            ->assertSee('#910001')
            ->assertSee('#910002')
            ->assertDontSee('Other Victim');
    }

    public function test_concatenated_report_shows_the_estimated_value_of_lost_sets(): void
    {
        config(['services.albionkit.pricing_enabled' => true]);

        $this->createBattle(960001);
        $this->createBattle(960002);

        $item = $this->createItem('T6_HEAD_PLATE_SET1@3');
        $this->createDeath(960101, 960001, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(960102, 960002, 'player-one', 'Player One', 'linhir-guild', $item);

        $this->fakeItemPrice($item->unique_name, ['Lymhurst' => 100000, 'Martlock' => 120000]);

        Livewire::test(MultiBattleShow::class, ['ids' => '960001,960002'])
            ->assertSet('linhirTotals.estimated_value', 220000)
            ->assertSee('220.000 silver estimados')
            ->assertSee('Valor estimado: 220.000 silver')
            ->assertSee('Valor estimado del set: 110.000 silver');
    }

    public function test_single_battle_report_shows_the_estimated_value_of_the_lost_set(): void
    {
        config(['services.albionkit.pricing_enabled' => true]);

        $this->createBattle(970001);

        $item = $this->createItem('T6_HEAD_PLATE_SET1@3');
        $this->createDeath(970101, 970001, 'player-one', 'Player One', 'linhir-guild', $item);

        $this->fakeItemPrice($item->unique_name, ['Lymhurst' => 100000, 'Martlock' => 120000]);

        Livewire::test(BattleShow::class, ['id' => 970001])
            ->assertSet('linhirTotals.estimated_value', 110000)
            ->assertSee('Valor estimado: 110.000 silver')
            ->assertSee('Valor estimado del set: 110.000 silver');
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

    public function test_each_linhir_death_offers_its_own_reequipment_request_button(): void
    {
        $officer = $this->reequipmentOfficer();
        $this->actingAs($officer);

        $this->createBattle(930001);
        $this->createBattle(930002);

        $item = $this->createItem('T6_HEAD_PLATE_SET1@3');
        $this->createDeath(930101, 930001, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(930102, 930002, 'player-one', 'Player One', 'linhir-guild', $item);

        Personaje::create([
            'Name' => 'Player One',
            'Id_albion' => 'player-one',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => 'discord-player-one',
        ]);

        Livewire::test(MultiBattleShow::class, ['ids' => '930001,930002'])
            ->assertSeeHtml('requestReequipment(930101)')
            ->assertSeeHtml('requestReequipment(930102)')
            ->call('requestReequipment', 930101)
            ->assertSet('reequipmentMessage', 'Solicitud de reequipo registrada.')
            ->assertSee('Pendiente')
            ->assertSeeHtml('requestReequipment(930102)')
            ->assertDontSeeHtml('requestReequipment(930101)')
            ->call('requestReequipment', 930101)
            ->assertSet('reequipmentError', 'Ya existe una solicitud para esta muerte.');

        $this->assertDatabaseHas('reequipment_requests', [
            'kill_event_id' => 930101,
            'status' => 'pending',
            'requested_for_discord_user_id' => 'discord-player-one',
        ]);
    }

    public function test_single_battle_report_offers_one_reequipment_button_per_death(): void
    {
        $officer = $this->reequipmentOfficer();
        $this->actingAs($officer);

        $this->createBattle(940001);

        $item = $this->createItem('T7_HEAD_PLATE_SET1');
        $this->createDeath(940101, 940001, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(940102, 940001, 'player-one', 'Player One', 'linhir-guild', $item);

        Personaje::create([
            'Name' => 'Player One',
            'Id_albion' => 'player-one',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => 'discord-player-one',
        ]);

        Livewire::test(BattleShow::class, ['id' => 940001])
            ->assertSee('Equipamiento Perdido por Linhir')
            ->assertSee('2 muertes')
            ->assertSeeHtml('requestReequipment(940101)')
            ->assertSeeHtml('requestReequipment(940102)')
            ->call('requestReequipment', 940102)
            ->assertSet('reequipmentMessage', 'Solicitud de reequipo registrada.')
            ->assertSee('Pendiente');

        $this->assertDatabaseHas('reequipment_requests', [
            'kill_event_id' => 940102,
            'status' => 'pending',
            'requested_for_discord_user_id' => 'discord-player-one',
        ]);
    }

    public function test_members_only_get_buttons_for_their_own_linked_deaths(): void
    {
        $member = User::factory()->create();
        $this->linkDiscordAccount($member, 'discord-player-one');
        $this->actingAs($member);

        $this->createBattle(950001);
        $this->createBattle(950002);

        $item = $this->createItem('T5_HEAD_PLATE_SET1');
        $this->createDeath(950101, 950001, 'player-one', 'Player One', 'linhir-guild', $item);
        $this->createDeath(950102, 950002, 'player-two', 'Player Two', 'linhir-guild', $item);

        Personaje::create([
            'Name' => 'Player One',
            'Id_albion' => 'player-one',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => 'discord-player-one',
        ]);
        Personaje::create([
            'Name' => 'Player Two',
            'Id_albion' => 'player-two',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => 'discord-player-two',
        ]);

        Livewire::test(MultiBattleShow::class, ['ids' => '950001,950002'])
            ->assertSeeHtml('requestReequipment(950101)')
            ->assertDontSeeHtml('requestReequipment(950102)')
            ->assertSee('Solo el miembro u oficial')
            ->call('requestReequipment', 950102)
            ->assertSet(
                'reequipmentError',
                'Esta muerte no corresponde a tu personaje. '
                .'Solo la persona afectada o un oficial puede solicitar el reequipo.'
            )
            ->call('requestReequipment', 950101)
            ->assertSet('reequipmentMessage', 'Solicitud de reequipo registrada.')
            ->assertSet('reequipmentError', null);

        $this->assertDatabaseHas('reequipment_requests', [
            'kill_event_id' => 950101,
            'status' => 'pending',
            'requested_by_discord_user_id' => 'discord-player-one',
        ]);
        $this->assertDatabaseMissing('reequipment_requests', [
            'kill_event_id' => 950102,
        ]);
    }

    private function fakeItemPrice(string $itemType, array $cityPrices): void
    {
        $rows = collect($cityPrices)->map(fn (int $price, string $city) => [
            'item_id' => $itemType,
            'city' => $city,
            'quality' => 2,
            'sell_price_min' => $price,
            'sell_price_min_date' => '2026-12-14T06:00:00',
            'sell_price_max' => $price,
            'sell_price_max_date' => '2026-12-14T06:00:00',
            'buy_price_min' => 0,
            'buy_price_min_date' => '0001-01-01T00:00:00',
            'buy_price_max' => 0,
            'buy_price_max_date' => '0001-01-01T00:00:00',
        ])->values()->all();

        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => $rows,
                'meta' => ['timestamp' => now()->toIso8601String()],
                'error' => null,
            ]),
        ]);
    }

    private function reequipmentOfficer(): User
    {
        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));

        return $officer;
    }

    private function linkDiscordAccount(User $user, string $discordUserId): void
    {
        AuthProvider::create([
            'user_id' => $user->id,
            'provider' => 'discord',
            'nickname' => 'Member',
            'avatar' => '',
            'provider_id' => $discordUserId,
            'token' => '',
            'login_at' => now(),
        ]);
    }

    private function createItem(string $uniqueName): Item
    {
        return Item::create([
            'unique_name' => $uniqueName,
            'item_type' => 'Head',
            'tier' => 6,
            'enchantment_level' => 3,
            'sprite_name' => 'T6_HEAD_PLATE_SET1',
            'localized_names' => ['ES-ES' => 'Casco de soldado del maestro'],
        ]);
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
