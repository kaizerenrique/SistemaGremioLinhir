<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\Guild;
use App\Models\Item;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ItemLocalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.linhir_gremio_id' => 'linhir-guild']);
        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir']);
        Storage::fake('local');
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
    }

    public function test_catalog_names_are_applied_and_returned_in_spanish(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response([[
                'UniqueName' => 'T6_HEAD_PLATE_SET1@3',
                'LocalizedNames' => [
                    'EN-US' => "Master's Soldier Helmet",
                    'ES-ES' => 'Casco de soldado del maestro',
                ],
                'LocalizedDescriptions' => [
                    'ES-ES' => 'Casco de placas de soldado.',
                ],
            ]]),
        ]);

        $item = Item::create([
            'unique_name' => 'T6_HEAD_PLATE_SET1@3',
            'item_type' => 'Head',
            'tier' => 6,
            'enchantment_level' => 3,
            'sprite_name' => 'T6_HEAD_PLATE_SET1',
            'localized_names' => null,
        ]);

        $this->createDeathWithItem(3001, $item->unique_name);

        $this->artisan('app:sync-item-names')->assertSuccessful();

        $item->refresh();
        $this->assertSame('Casco de soldado del maestro', $item->localized_names['ES-ES']);
        $this->assertSame('Casco de soldado del maestro', $item->display_name);

        $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonPath('events.0.equipment.0.name', 'Casco de soldado del maestro');
    }

    public function test_items_missing_from_the_catalog_use_the_official_api(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response([]),
            '*items/T9_STRANGE_WEAPON/data*' => Http::response([
                'itemType' => 'MainHand',
                'tier' => 9,
                'enchantmentLevel' => 0,
                'spriteName' => 'T9_STRANGE_WEAPON',
                'localizedNames' => ['ES-ES' => 'Arma extraña'],
                'localizedDescriptions' => ['ES-ES' => 'Arma de prueba.'],
            ]),
        ]);

        $item = Item::create([
            'unique_name' => 'T9_STRANGE_WEAPON',
            'item_type' => null,
            'tier' => 9,
            'enchantment_level' => 0,
            'sprite_name' => 'T9_STRANGE_WEAPON',
            'localized_names' => null,
        ]);

        $this->artisan('app:sync-item-names')->assertSuccessful();

        $item->refresh();
        $this->assertSame('Arma extraña', $item->display_name);
        $this->assertSame('MainHand', $item->item_type);
    }

    public function test_command_fails_cleanly_without_catalog_or_cache(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response('error', 500),
        ]);

        $this->artisan('app:sync-item-names')->assertFailed();
    }

    public function test_command_backfills_missing_tier_from_the_unique_name(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response([]),
        ]);

        $item = Item::create([
            'unique_name' => 'T6_HEAD_PLATE_SET1@3',
            'item_type' => null,
            'tier' => null,
            'enchantment_level' => 0,
            'sprite_name' => 'T6_HEAD_PLATE_SET1',
            'localized_names' => null,
        ]);

        $this->artisan('app:sync-item-names', ['--api-limit' => 0])->assertSuccessful();

        $item->refresh();
        $this->assertSame(6, (int) $item->tier);
        $this->assertSame('Head', $item->item_type);
        $this->assertSame(3, (int) $item->enchantment_level);
    }

    private function createDeathWithItem(int $eventId, string $itemType): void
    {
        $battle = Battle::create([
            'id' => $eventId + 10000,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'timeout' => now(),
            'total_fame' => 1000,
            'total_kills' => 1,
            'events_synced_at' => now(),
        ]);

        $event = KillEvent::create([
            'id' => $eventId,
            'battle_id' => $battle->id,
            'timestamp' => now()->subMinutes(30),
            'killer_id' => 'killer-'.$eventId,
            'killer_name' => 'Killer '.$eventId,
            'victim_id' => 'albion-'.$eventId,
            'victim_name' => 'Player '.$eventId,
            'victim_guild_id' => 'linhir-guild',
        ]);

        KillEventEquipment::create([
            'kill_event_id' => $event->id,
            'player_role' => 'victim',
            'slot' => 'Head',
            'item_type' => $itemType,
            'count' => 1,
            'quality' => 2,
        ]);
    }
}
