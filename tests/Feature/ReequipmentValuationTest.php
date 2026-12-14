<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Reequipment\ReequipmentManagement;
use App\Models\Battle;
use App\Models\Guild;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Models\Personaje;
use App\Models\ReequipmentRequest;
use App\Models\User;
use App\Services\Reequipment\ReequipmentValuationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReequipmentValuationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.linhir_gremio_id' => 'linhir-guild',
            'services.albionkit.pricing_enabled' => true,
        ]);

        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir']);
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
    }

    public function test_announcements_expose_the_median_city_value_and_ignore_the_black_market(): void
    {
        $event = $this->createDeath(5001, [
            ['slot' => 'Head', 'item_type' => 'T8_HEAD_CLOTH_SET1', 'count' => 1, 'quality' => 2],
            ['slot' => 'Bag', 'item_type' => 'T4_BAG', 'count' => 2, 'quality' => 0],
        ]);

        $this->fakeMarket([
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Lymhurst', sellMin: 100000),
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Martlock', sellMin: 120000),
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Black Market', bmBuy: 999999),
            $this->priceRow('T4_BAG', 'Thetford', sellMin: 3000),
            $this->priceRow('T4_BAG', 'Black Market', bmBuy: 50000),
        ]);

        $response = $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonPath('events.0.event_id', $event->id)
            // 110.000 (mediana de Lymhurst/Martlock) + 2 × 3.000; el Black Market se ignora.
            ->assertJsonPath('events.0.estimated_value.total', 116000)
            ->assertJsonPath('events.0.estimated_value.basis', 'cities')
            ->assertJsonPath('events.0.estimated_value.confidence', 'media')
            ->assertJsonPath('events.0.estimated_value.priced_items', 2)
            ->assertJsonPath('events.0.estimated_value.unpriced_items', 0);

        $equipment = collect($response->json('events.0.equipment'))->keyBy('item_type');

        $this->assertSame(110000, $equipment['T8_HEAD_CLOTH_SET1']['unit_price']);
        $this->assertSame('cities', $equipment['T8_HEAD_CLOTH_SET1']['price_source']);
        $this->assertSame(6000, $equipment['T4_BAG']['line_total']);

        Http::assertSent(fn ($request) => str_contains($request['items'], 'T4_BAG')
            && (int) $request['quality'] === 1);
    }

    public function test_falls_back_to_the_black_market_and_flags_low_confidence(): void
    {
        $this->createDeath(5002, [
            ['slot' => 'MainHand', 'item_type' => 'T8_MAIN_SWORD', 'count' => 1, 'quality' => 1],
        ]);

        $this->fakeMarket([
            $this->priceRow('T8_MAIN_SWORD', 'Lymhurst'),
            $this->priceRow('T8_MAIN_SWORD', 'Black Market', bmBuy: 208450),
        ]);

        $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonPath('events.0.estimated_value.total', 208450)
            ->assertJsonPath('events.0.estimated_value.basis', 'black_market')
            ->assertJsonPath('events.0.estimated_value.confidence', 'baja')
            ->assertJsonPath('events.0.equipment.0.price_source', 'black_market');
    }

    public function test_reference_value_uses_the_median_instead_of_the_average(): void
    {
        $event = $this->createDeath(5003, [
            ['slot' => 'Chest', 'item_type' => 'T6_ARMOR_PLATE_SET1', 'count' => 1, 'quality' => 1],
        ]);

        $this->fakeMarket([
            $this->priceRow('T6_ARMOR_PLATE_SET1', 'Lymhurst', sellMin: 100),
            $this->priceRow('T6_ARMOR_PLATE_SET1', 'Martlock', sellMin: 100),
            $this->priceRow('T6_ARMOR_PLATE_SET1', 'Thetford', sellMin: 100),
            $this->priceRow('T6_ARMOR_PLATE_SET1', 'Bridgewatch', sellMin: 1000),
        ]);

        $valuation = app(ReequipmentValuationService::class)->forEvent($event);

        $this->assertSame(100, $valuation['total']);
        $this->assertSame('alta', $valuation['confidence']);
    }

    public function test_items_without_market_data_are_reported_as_unpriced(): void
    {
        $event = $this->createDeath(5004, [
            ['slot' => 'Head', 'item_type' => 'T9_STRANGE_WEAPON', 'count' => 1, 'quality' => 1],
        ]);

        $this->fakeMarket([
            $this->priceRow('T9_STRANGE_WEAPON', 'Lymhurst'),
            $this->priceRow('T9_STRANGE_WEAPON', 'Black Market'),
        ]);

        $valuation = app(ReequipmentValuationService::class)->forEvent($event);

        $this->assertNull($valuation['total']);
        $this->assertNull($valuation['confidence']);
        $this->assertSame(0, $valuation['priced_items']);
        $this->assertSame(1, $valuation['unpriced_items']);
        $this->assertNull($valuation['items'][0]['unit_price']);
    }

    public function test_prices_are_cached_between_valuations(): void
    {
        $event = $this->createDeath(5005, [
            ['slot' => 'Head', 'item_type' => 'T8_HEAD_CLOTH_SET1', 'count' => 1, 'quality' => 2],
        ]);

        $this->fakeMarket([
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Lymhurst', sellMin: 100000),
        ]);

        $service = app(ReequipmentValuationService::class);
        $service->forEvent($event);
        $service->forEvent($event->fresh());

        Http::assertSentCount(1);
    }

    public function test_pending_requests_expose_valuations_keyed_by_request(): void
    {
        $event = $this->createDeath(5006, [
            ['slot' => 'Head', 'item_type' => 'T8_HEAD_CLOTH_SET1', 'count' => 1, 'quality' => 2],
        ]);
        $character = $this->createCharacter($event, 'discord-member');
        $request = ReequipmentRequest::create([
            'kill_event_id' => $event->id,
            'requested_for_discord_user_id' => 'discord-member',
            'personaje_id' => $character->id,
            'status' => 'pending',
        ]);

        $this->fakeMarket([
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Lymhurst', sellMin: 100000),
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Martlock', sellMin: 120000),
        ]);

        $this->getJson('/api/bot/reequipments/requests/pending?reviewer_discord_user_id=discord-officer&reviewer_is_officer=1')
            ->assertOk()
            ->assertJsonPath("valuations.{$request->id}.total", 110000)
            ->assertJsonPath("valuations.{$request->id}.currency", 'silver');
    }

    public function test_management_page_shows_the_reference_value_in_requests_and_pending_deaths(): void
    {
        $requestedDeath = $this->createDeath(5007, [
            ['slot' => 'Head', 'item_type' => 'T8_HEAD_CLOTH_SET1', 'count' => 1, 'quality' => 2],
        ]);
        $character = $this->createCharacter($requestedDeath, 'discord-member');
        ReequipmentRequest::create([
            'kill_event_id' => $requestedDeath->id,
            'requested_for_discord_user_id' => 'discord-member',
            'personaje_id' => $character->id,
            'status' => 'pending',
        ]);

        $pendingDeath = $this->createDeath(5008, [
            ['slot' => 'Head', 'item_type' => 'T8_HEAD_CLOTH_SET1', 'count' => 1, 'quality' => 2],
        ]);
        $this->createCharacter($pendingDeath, 'discord-pending');

        $this->fakeMarket([
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Lymhurst', sellMin: 100000),
            $this->priceRow('T8_HEAD_CLOTH_SET1', 'Martlock', sellMin: 120000),
        ]);

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));

        $html = Livewire::actingAs($officer)
            ->test(ReequipmentManagement::class)
            ->assertSee('Detalle por pieza')
            ->html();

        $this->assertSame(2, substr_count($html, 'Valor referencia: 110.000 silver'));
    }

    private function fakeMarket(array $rows): void
    {
        Http::fake([
            'api.albionkit.com/*' => Http::response([
                'data' => $rows,
                'meta' => ['timestamp' => now()->toIso8601String()],
                'error' => null,
            ]),
        ]);
    }

    private function priceRow(
        string $itemId,
        string $city,
        int $sellMin = 0,
        int $bmBuy = 0,
        int $quality = 1,
    ): array {
        $date = '2026-12-14T06:00:00';

        return [
            'item_id' => $itemId,
            'city' => $city,
            'quality' => $quality,
            'sell_price_min' => $sellMin,
            'sell_price_min_date' => $sellMin > 0 ? $date : '0001-01-01T00:00:00',
            'sell_price_max' => $sellMin,
            'sell_price_max_date' => $sellMin > 0 ? $date : '0001-01-01T00:00:00',
            'buy_price_min' => $bmBuy,
            'buy_price_min_date' => $bmBuy > 0 ? $date : '0001-01-01T00:00:00',
            'buy_price_max' => $bmBuy,
            'buy_price_max_date' => $bmBuy > 0 ? $date : '0001-01-01T00:00:00',
        ];
    }

    private function createDeath(int $id, array $equipment): KillEvent
    {
        $battle = Battle::create([
            'id' => $id + 10000,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'timeout' => now(),
            'total_fame' => 1000,
            'total_kills' => 1,
            'events_synced_at' => now(),
        ]);

        $event = KillEvent::create([
            'id' => $id,
            'battle_id' => $battle->id,
            'timestamp' => now()->subMinutes(30),
            'killer_id' => 'killer-'.$id,
            'killer_name' => 'Killer '.$id,
            'victim_id' => 'albion-'.$id,
            'victim_name' => 'Player '.$id,
            'victim_guild_id' => 'linhir-guild',
        ]);

        foreach ($equipment as $row) {
            KillEventEquipment::create($row + [
                'kill_event_id' => $event->id,
                'player_role' => 'victim',
            ]);
        }

        return $event;
    }

    private function createCharacter(KillEvent $event, string $discordUserId): Personaje
    {
        return Personaje::create([
            'Name' => $event->victim_name,
            'Id_albion' => $event->victim_id,
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => $discordUserId,
        ]);
    }
}
