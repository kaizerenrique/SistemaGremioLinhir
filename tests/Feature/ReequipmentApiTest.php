<?php

namespace Tests\Feature;

use App\Jobs\ProcessBattle;
use App\Livewire\Modulo\Reequipment\ReequipmentManagement;
use App\Models\AuthProvider;
use App\Models\Battle;
use App\Models\Guild;
use App\Models\KillEvent;
use App\Models\KillEventEquipment;
use App\Models\Personaje;
use App\Models\ReequipmentRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Albion\KillEventSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReequipmentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.linhir_gremio_id' => 'linhir-guild']);
        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir']);
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
    }

    public function test_request_event_migration_resumes_after_index_creation_failure(): void
    {
        Schema::table('reequipment_request_events', function (Blueprint $table) {
            $table->dropIndex('reequip_req_events_req_created_at_idx');
        });

        $migration = require database_path('migrations/2026_12_08_100100_create_reequipment_requests_tables.php');
        $migration->up();

        $this->assertTrue(Schema::hasIndex(
            'reequipment_request_events',
            'reequip_req_events_req_created_at_idx'
        ));
    }

    public function test_only_complete_linhir_deaths_with_victim_equipment_are_announced(): void
    {
        $eligible = $this->createDeath(1001);
        $this->createDeath(1002, synced: false);
        Guild::create(['id' => 'other-guild', 'name' => 'Other']);
        $this->createDeath(1003, guildId: 'other-guild');
        $this->createDeath(1004, equipment: false);

        $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.event_id', $eligible->id)
            ->assertJsonPath('events.0.victim_name', 'Player 1001')
            ->assertJsonPath('events.0.equipment.0.item_type', 'T8_HEAD_CLOTH_SET1');
    }

    public function test_a_linked_member_can_request_their_death_once_and_officers_can_resolve_it(): void
    {
        $event = $this->createDeath(1101);
        $this->createCharacter($event, 'discord-member');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-member',
        ])
            ->assertCreated()
            ->assertJsonPath('request.status', 'pending');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-member',
        ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya existe una solicitud para esta muerte.');

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));
        $this->linkDiscordAccount($officer, 'discord-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $request = ReequipmentRequest::where('kill_event_id', $event->id)->firstOrFail();

        $this->postJson("/api/bot/reequipments/requests/{$request->id}/approve", [
            'actor_discord_user_id' => 'discord-officer',
            'notes' => 'Validado por oficial.',
        ])
            ->assertOk()
            ->assertJsonPath('request.status', 'approved');

        $this->postJson("/api/bot/reequipments/requests/{$request->id}/deliver", [
            'actor_discord_user_id' => 'discord-officer',
            'notes' => 'Equipo entregado en la base.',
        ])
            ->assertOk()
            ->assertJsonPath('request.status', 'delivered');

        $this->assertDatabaseCount('reequipment_request_events', 3);
        $this->assertDatabaseHas('reequipment_request_events', [
            'reequipment_request_id' => $request->id,
            'action' => 'delivered',
            'actor_discord_user_id' => 'discord-officer',
            'notes' => 'Equipo entregado en la base.',
        ]);
    }

    public function test_member_cannot_claim_an_unlinked_or_another_members_character(): void
    {
        $event = $this->createDeath(1201);
        $this->createCharacter($event, 'discord-owner');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-other',
        ])
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Esta muerte no corresponde a tu personaje. '
                .'Solo la persona afectada o un oficial puede solicitar el reequipo.'
            );

        $this->assertDatabaseCount('reequipment_requests', 0);
    }

    public function test_discord_link_on_the_web_account_can_authorize_the_character_claim(): void
    {
        $event = $this->createDeath(1251);
        $member = User::factory()->create();
        $this->linkDiscordAccount($member, 'discord-linked-account');
        Personaje::create([
            'user_id' => $member->id,
            'Name' => $event->victim_name,
            'Id_albion' => $event->victim_id,
            'GuildId' => 'linhir-guild',
            'miembro' => true,
        ]);

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-linked-account',
        ])
            ->assertCreated()
            ->assertJsonPath('request.requested_for_discord_user_id', 'discord-linked-account');
    }

    public function test_officer_may_create_a_request_for_a_linked_member(): void
    {
        $event = $this->createDeath(1301);
        $this->createCharacter($event, 'discord-member');

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));
        $this->linkDiscordAccount($officer, 'discord-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-officer',
            'requested_for_discord_user_id' => 'discord-member',
        ])
            ->assertCreated()
            ->assertJsonPath('request.requested_for_discord_user_id', 'discord-member')
            ->assertJsonPath('request.requested_by_discord_user_id', 'discord-officer');
    }

    public function test_officer_without_explicit_target_resolves_the_victims_discord(): void
    {
        $event = $this->createDeath(1351);
        $this->createCharacter($event, 'discord-member');

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));
        $this->linkDiscordAccount($officer, 'discord-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-officer',
        ])
            ->assertCreated()
            ->assertJsonPath('request.requested_for_discord_user_id', 'discord-member')
            ->assertJsonPath('request.requested_by_discord_user_id', 'discord-officer');
    }

    public function test_member_without_officer_permission_cannot_create_a_request_for_someone_else(): void
    {
        $event = $this->createDeath(1401);
        $this->createCharacter($event, 'discord-member');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-member',
            'requested_for_discord_user_id' => 'discord-other',
        ])->assertForbidden();

        $this->assertDatabaseCount('reequipment_requests', 0);
    }

    public function test_announcement_acknowledgement_is_persisted_idempotently(): void
    {
        $event = $this->createDeath(1501);

        $payload = ['channel_id' => 'discord-channel', 'message_id' => 'discord-message'];
        $this->postJson("/api/bot/reequipments/events/{$event->id}/announced", $payload)
            ->assertOk()
            ->assertJsonPath('event_id', $event->id);

        $this->postJson("/api/bot/reequipments/events/{$event->id}/announced", [
            'channel_id' => 'another-channel',
            'message_id' => 'another-message',
        ])->assertOk();

        $this->assertDatabaseHas('kill_events', [
            'id' => $event->id,
            'discord_announcement_channel_id' => 'discord-channel',
            'discord_announcement_message_id' => 'discord-message',
        ]);
    }

    public function test_rejected_requests_require_a_reason_and_cannot_be_delivered(): void
    {
        $event = $this->createDeath(1601);
        $this->createCharacter($event, 'discord-member');
        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-member',
        ])->assertCreated();

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));
        $this->linkDiscordAccount($officer, 'discord-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $request = ReequipmentRequest::where('kill_event_id', $event->id)->firstOrFail();

        $this->postJson("/api/bot/reequipments/requests/{$request->id}/reject", [
            'actor_discord_user_id' => 'discord-officer',
        ])->assertUnprocessable();

        $this->postJson("/api/bot/reequipments/requests/{$request->id}/deliver", [
            'actor_discord_user_id' => 'discord-officer',
        ])->assertStatus(409);

        $this->assertDatabaseCount('reequipment_request_events', 1);
    }

    public function test_management_page_requires_the_reequipment_permission(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/reequipos')
            ->assertForbidden();

        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));

        $this->actingAs($officer)
            ->get('/admin/reequipos')
            ->assertOk()
            ->assertSee('Solicitudes de reequipo');
    }

    public function test_officers_can_see_requests_of_any_status_without_permission_seeder(): void
    {
        $event = $this->createDeath(1901);
        $character = $this->createCharacter($event, 'discord-member');
        ReequipmentRequest::create([
            'kill_event_id' => $event->id,
            'requested_for_discord_user_id' => 'discord-member',
            'personaje_id' => $character->id,
            'status' => 'delivered',
        ]);

        $officer = User::factory()->create();
        $officer->assignRole(Role::findOrCreate('Oficial', 'web'));

        $this->actingAs($officer)
            ->get('/admin/reequipos')
            ->assertOk()
            ->assertSee('Player 1901')
            ->assertSee('Entregada')
            ->assertSee('Gestión de reequipos');
    }

    public function test_requests_can_be_searched_by_member_name_with_independent_pagination(): void
    {
        $officer = $this->reequipmentOfficer();

        foreach (range(1960, 1976) as $id) {
            $event = $this->createDeath($id);
            $character = $this->createCharacter($event, 'discord-member-'.$id);
            ReequipmentRequest::create([
                'kill_event_id' => $event->id,
                'requested_for_discord_user_id' => 'discord-member-'.$id,
                'personaje_id' => $character->id,
                'status' => 'pending',
            ]);
        }

        $component = Livewire::actingAs($officer)->test(ReequipmentManagement::class);

        $this->assertCount(15, $component->viewData('requests')->items());

        $component->call('gotoPage', 2, 'requestsPage');
        $this->assertCount(2, $component->viewData('requests')->items());

        $component->set('requestSearch', '1973')
            ->assertSee('Player 1973')
            ->assertDontSee('Player 1972');

        $this->assertCount(1, $component->viewData('requests')->items());
        $this->assertSame(1, $component->viewData('requests')->currentPage());
    }

    public function test_eligible_deaths_can_be_searched_by_name_with_independent_pagination(): void
    {
        $officer = $this->reequipmentOfficer();

        foreach (range(1980, 1996) as $id) {
            $event = $this->createDeath($id);
            $this->createCharacter($event, 'discord-member-'.$id);
        }

        $component = Livewire::actingAs($officer)->test(ReequipmentManagement::class);

        $this->assertCount(15, $component->viewData('eligibleDeaths')->items());

        $component->call('gotoPage', 2, 'deathsPage');
        $this->assertCount(2, $component->viewData('eligibleDeaths')->items());

        $component->set('deathSearch', '1991')
            ->assertSee('Player 1991')
            ->assertDontSee('Player 1990');

        $this->assertCount(1, $component->viewData('eligibleDeaths')->items());
    }

    public function test_management_page_shows_request_statistics(): void
    {
        $officer = $this->reequipmentOfficer();

        $statuses = ['pending', 'pending', 'approved', 'delivered', 'delivered', 'delivered', 'rejected'];

        foreach ($statuses as $index => $status) {
            $event = $this->createDeath(3000 + $index);
            $character = $this->createCharacter($event, 'discord-stat-'.$index);
            ReequipmentRequest::create([
                'kill_event_id' => $event->id,
                'requested_for_discord_user_id' => 'discord-stat-'.$index,
                'personaje_id' => $character->id,
                'status' => $status,
            ]);
        }

        $pendingDeath = $this->createDeath(3020);
        $this->createCharacter($pendingDeath, 'discord-stat-pending-death');

        $component = Livewire::actingAs($officer)->test(ReequipmentManagement::class);

        $stats = $component->viewData('stats');
        $this->assertSame(2, $stats['pending']);
        $this->assertSame(1, $stats['approved']);
        $this->assertSame(3, $stats['delivered']);
        $this->assertSame(1, $stats['rejected']);
        $this->assertSame(7, $stats['total']);
        $this->assertSame(1, $stats['pending_deaths']);

        $component->assertSee('Solicitudes pendientes')
            ->assertSee('Muertes sin solicitud');
    }

    public function test_management_requests_pagination_is_independent_from_deaths_pagination(): void
    {
        $officer = $this->reequipmentOfficer();

        foreach (range(3100, 3115) as $id) {
            $event = $this->createDeath($id);
            $character = $this->createCharacter($event, 'discord-page-'.$id);
            ReequipmentRequest::create([
                'kill_event_id' => $event->id,
                'requested_for_discord_user_id' => 'discord-page-'.$id,
                'personaje_id' => $character->id,
                'status' => 'pending',
            ]);
        }

        foreach (range(3120, 3135) as $id) {
            $event = $this->createDeath($id);
            $this->createCharacter($event, 'discord-death-page-'.$id);
        }

        $component = Livewire::actingAs($officer)->test(ReequipmentManagement::class)
            ->assertSee("gotoPage(2, 'requestsPage')", false)
            ->assertSee("gotoPage(2, 'deathsPage')", false);

        $component->call('gotoPage', 2, 'requestsPage')
            ->assertSet('paginators.requestsPage', 2)
            ->assertSet('paginators.deathsPage', 1);
    }

    public function test_incomplete_event_pages_are_not_marked_synced(): void
    {
        Http::fake([
            '*battles/170001' => Http::response([
                'id' => 170001,
                'startTime' => now()->subHour()->toIso8601String(),
                'endTime' => now()->toIso8601String(),
                'timeout' => now()->addHour()->toIso8601String(),
                'totalFame' => 1000,
                'totalKills' => 1,
                'alliances' => [],
                'guilds' => [],
                'players' => [],
            ]),
            '*events/battle/170001*' => Http::response(['invalid' => 'not a list']),
        ]);

        try {
            (new ProcessBattle(170001))->handle();
            $this->fail('The job should reject a malformed event page.');
        } catch (RuntimeException) {
            $this->assertDatabaseHas('battles', [
                'id' => 170001,
                'events_synced_at' => null,
            ]);
            $this->assertDatabaseCount('kill_events', 0);
        }
    }

    public function test_reprocessing_a_battle_replaces_equipment_instead_of_duplicating_it(): void
    {
        $battleData = [
            'id' => 170002,
            'startTime' => now()->subHour()->toIso8601String(),
            'endTime' => now()->toIso8601String(),
            'timeout' => now()->addHour()->toIso8601String(),
            'totalFame' => 1000,
            'totalKills' => 1,
            'alliances' => [],
            'guilds' => ['linhir-guild' => ['name' => 'Linhir', 'allianceId' => null]],
            'players' => [],
        ];
        $eventData = [
            'EventId' => 170003,
            'TimeStamp' => now()->toIso8601String(),
            'Killer' => [
                'Id' => 'killer-id',
                'Name' => 'Killer',
                'GuildId' => null,
                'AllianceId' => null,
                'AverageItemPower' => 0,
                'KillFame' => 0,
                'Equipment' => [],
            ],
            'Victim' => [
                'Id' => 'albion-victim',
                'Name' => 'Victim',
                'GuildId' => 'linhir-guild',
                'AllianceId' => null,
                'AverageItemPower' => 0,
                'Equipment' => [
                    'Head' => ['Type' => 'T8_HEAD_CLOTH_SET1', 'Count' => 1, 'Quality' => 2],
                ],
            ],
            'numberOfParticipants' => 1,
            'groupMemberCount' => 1,
            'KillArea' => 'Black Zone',
            'Participants' => [],
        ];

        Http::fake([
            '*battles/170002' => Http::response($battleData),
            '*events/battle/170002*' => Http::response([$eventData]),
            '*items/T8_HEAD_CLOTH_SET1/data' => Http::response([
                'itemType' => 'Head',
                'tier' => 8,
                'enchantmentLevel' => 0,
                'localizedNames' => ['EN-US' => 'Cloth Hood'],
            ]),
        ]);

        (new ProcessBattle(170002))->handle();
        $this->assertDatabaseCount('kill_event_equipment', 1);
        $this->assertNotNull(Battle::findOrFail(170002)->events_synced_at);

        (new ProcessBattle(170002))->handle();
        $this->assertDatabaseCount('kill_event_equipment', 1);
        $this->assertDatabaseHas('kill_events', ['id' => 170003]);
        $this->assertNotNull(Battle::findOrFail(170002)->events_synced_at);
    }

    public function test_skirmish_death_without_battle_is_announced(): void
    {
        $event = KillEvent::create([
            'id' => 2001,
            'battle_id' => null,
            'timestamp' => now()->subMinutes(10),
            'killer_id' => 'killer-skirmish',
            'killer_name' => 'Killer',
            'victim_id' => 'victim-skirmish',
            'victim_name' => 'Skirmish Victim',
            'victim_guild_id' => 'linhir-guild',
        ]);
        KillEventEquipment::create([
            'kill_event_id' => $event->id,
            'player_role' => 'victim',
            'slot' => 'Head',
            'item_type' => 'T6_HEAD_CLOTH_SET1',
            'count' => 1,
            'quality' => 1,
        ]);

        $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonCount(1, 'events')
            ->assertJsonPath('events.0.event_id', 2001)
            ->assertJsonPath('events.0.battle_id', null)
            ->assertJsonPath('events.0.battle_url', null);
    }

    public function test_deaths_older_than_the_lookback_window_are_not_announced(): void
    {
        $event = $this->createDeath(2051);
        $event->update(['timestamp' => now()->subDays(20)]);

        $this->getJson('/api/bot/reequipments/announcements/pending')
            ->assertOk()
            ->assertJsonCount(0, 'events');
    }

    public function test_battle_sync_recovers_after_rate_limit(): void
    {
        $calls = 0;

        Http::fake(function ($request) use (&$calls) {
            if (str_contains($request->url(), 'battles/180001')) {
                $calls++;

                if ($calls === 1) {
                    return Http::response('error code: 1015', 429, ['Retry-After' => '0']);
                }

                return Http::response([
                    'id' => 180001,
                    'startTime' => now()->subHour()->toIso8601String(),
                    'endTime' => now()->toIso8601String(),
                    'timeout' => now()->addHour()->toIso8601String(),
                    'totalFame' => 1000,
                    'totalKills' => 1,
                    'alliances' => [],
                    'guilds' => [],
                    'players' => [],
                ]);
            }

            if (str_contains($request->url(), 'events/battle/180001')) {
                return Http::response([[
                    'EventId' => 180002,
                    'TimeStamp' => now()->toIso8601String(),
                    'Killer' => [
                        'Id' => 'killer-id',
                        'Name' => 'Killer',
                        'GuildId' => null,
                        'AllianceId' => null,
                        'Equipment' => [],
                    ],
                    'Victim' => [
                        'Id' => 'linhir-victim',
                        'Name' => 'Linhir Victim',
                        'GuildId' => 'linhir-guild',
                        'AllianceId' => null,
                        'Equipment' => [
                            'Head' => ['Type' => 'T6_HEAD_CLOTH_SET1', 'Count' => 1, 'Quality' => 1],
                        ],
                    ],
                    'numberOfParticipants' => 1,
                    'groupMemberCount' => 1,
                    'KillArea' => 'Black Zone',
                ]]);
            }

            return Http::response([], 404);
        });

        (new ProcessBattle(180001))->handle();

        $this->assertSame(2, $calls);
        $this->assertNotNull(Battle::findOrFail(180001)->events_synced_at);
        $this->assertDatabaseHas('kill_events', ['id' => 180002, 'battle_id' => 180001]);
        $this->assertDatabaseHas('items', ['unique_name' => 'T6_HEAD_CLOTH_SET1', 'tier' => 6]);
    }

    public function test_sync_kill_events_command_captures_skirmishes_without_battle(): void
    {
        Personaje::create([
            'Name' => 'Linhir Victim',
            'Id_albion' => 'linhir-victim',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
        ]);

        Http::fake([
            '*players/*/deaths*' => Http::response([[
                'EventId' => 190001,
                'TimeStamp' => now()->subMinutes(5)->toIso8601String(),
                'Killer' => [
                    'Id' => 'killer-id',
                    'Name' => 'Killer',
                    'GuildId' => null,
                    'AllianceId' => null,
                    'Equipment' => [],
                ],
                'Victim' => [
                    'Id' => 'linhir-victim',
                    'Name' => 'Linhir Victim',
                    'GuildId' => 'linhir-guild',
                    'AllianceId' => null,
                    'Equipment' => [
                        'Head' => ['Type' => 'T6_HEAD_CLOTH_SET1', 'Count' => 1, 'Quality' => 1],
                    ],
                ],
                'BattleId' => null,
                'numberOfParticipants' => 2,
                'groupMemberCount' => 1,
                'KillArea' => 'Red Zone',
            ]]),
        ]);

        $this->artisan('app:sync-kill-events', ['--members' => 10])->assertSuccessful();

        $this->assertDatabaseHas('kill_events', [
            'id' => 190001,
            'battle_id' => null,
            'victim_guild_id' => 'linhir-guild',
        ]);
        $this->assertDatabaseHas('kill_event_equipment', [
            'kill_event_id' => 190001,
            'item_type' => 'T6_HEAD_CLOTH_SET1',
        ]);
    }

    public function test_officer_role_without_the_permission_can_manage_requests(): void
    {
        $event = $this->createDeath(1451);
        $this->createCharacter($event, 'discord-member');

        $officer = User::factory()->create();
        $officer->assignRole(Role::findOrCreate('Oficial', 'web'));
        $this->linkDiscordAccount($officer, 'discord-role-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-role-officer',
            'requested_for_discord_user_id' => 'discord-member',
        ])
            ->assertCreated()
            ->assertJsonPath('request.requested_by_discord_user_id', 'discord-role-officer');
    }

    public function test_bot_can_assert_officer_for_an_unlinked_officer(): void
    {
        $event = $this->createDeath(1461);
        $this->createCharacter($event, 'discord-member');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-unlinked-officer',
            'requested_for_discord_user_id' => 'discord-member',
            'actor_is_officer' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('request.requested_by_discord_user_id', 'discord-unlinked-officer');

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-unlinked-member',
            'requested_for_discord_user_id' => 'discord-member',
        ])->assertForbidden();

        $request = ReequipmentRequest::where('kill_event_id', $event->id)->firstOrFail();

        $this->postJson("/api/bot/reequipments/requests/{$request->id}/approve", [
            'actor_discord_user_id' => 'discord-unlinked-officer',
            'actor_is_officer' => true,
        ])
            ->assertOk()
            ->assertJsonPath('request.status', 'approved');

        $this->getJson('/api/bot/reequipments/requests/pending?reviewer_discord_user_id=discord-unlinked-officer&reviewer_is_officer=1')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_unlinked_character_reports_the_linking_requirement(): void
    {
        $event = $this->createDeath(1471);
        Personaje::create([
            'Name' => $event->victim_name,
            'Id_albion' => $event->victim_id,
            'GuildId' => 'linhir-guild',
            'miembro' => true,
        ]);

        $this->postJson('/api/bot/reequipments/requests', [
            'event_id' => $event->id,
            'actor_discord_user_id' => 'discord-member',
        ])
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'El personaje de esta muerte no está vinculado a una cuenta de Discord. '
                .'Vincula tu cuenta para solicitar el reequipo.'
            );
    }

    public function test_battle_sync_keeps_participant_damage_and_ip(): void
    {
        Http::fake([
            '*battles/185001' => Http::response([
                'id' => 185001,
                'startTime' => now()->subHour()->toIso8601String(),
                'endTime' => now()->toIso8601String(),
                'timeout' => now()->addHour()->toIso8601String(),
                'totalFame' => 1000,
                'totalKills' => 1,
                'alliances' => [],
                'guilds' => [],
                'players' => [
                    'player-x' => [
                        'name' => 'Player X',
                        'guildId' => null,
                        'allianceId' => null,
                        'kills' => 1,
                        'deaths' => 0,
                        'killFame' => 500,
                    ],
                ],
            ]),
            '*events/battle/185001*' => Http::response([[
                'EventId' => 185002,
                'TimeStamp' => now()->toIso8601String(),
                'Killer' => [
                    'Id' => 'player-x',
                    'Name' => 'Player X',
                    'GuildId' => null,
                    'AllianceId' => null,
                    'Equipment' => [],
                ],
                'Victim' => [
                    'Id' => 'player-y',
                    'Name' => 'Player Y',
                    'GuildId' => 'linhir-guild',
                    'AllianceId' => null,
                    'Equipment' => [],
                ],
                'numberOfParticipants' => 2,
                'groupMemberCount' => 1,
                'KillArea' => 'Black Zone',
                'Participants' => [
                    [
                        'Id' => 'player-x',
                        'Name' => 'Player X',
                        'GuildId' => null,
                        'AllianceId' => null,
                        'AverageItemPower' => 1450.5,
                        'DamageDone' => 98765,
                        'SupportHealingDone' => 4321,
                    ],
                ],
            ]]),
        ]);

        (new ProcessBattle(185001))->handle();

        $this->assertDatabaseHas('battle_participants', [
            'battle_id' => 185001,
            'player_id' => 'player-x',
            'average_item_power' => 1450.5,
            'damage_done' => 98765,
            'support_healing_done' => 4321,
            'kills' => 1,
        ]);
    }

    public function test_equipment_table_has_a_unique_slot_guard(): void
    {
        $this->assertTrue(Schema::hasIndex('kill_event_equipment', 'kee_event_role_slot_unique'));
    }

    public function test_equipment_sync_is_idempotent_per_slot(): void
    {
        $event = [
            'EventId' => 188001,
            'TimeStamp' => now()->toIso8601String(),
            'Killer' => [
                'Id' => 'killer-id',
                'Name' => 'Killer',
                'GuildId' => null,
                'AllianceId' => null,
                'Equipment' => [],
            ],
            'Victim' => [
                'Id' => 'victim-id',
                'Name' => 'Victim',
                'GuildId' => 'linhir-guild',
                'AllianceId' => null,
                'Equipment' => [
                    'Head' => ['Type' => 'T6_HEAD_CLOTH_SET1', 'Count' => 1, 'Quality' => 2],
                    'MainHand' => ['Type' => 'T6_2H_AXE', 'Count' => 1, 'Quality' => 1],
                ],
            ],
            'numberOfParticipants' => 2,
            'groupMemberCount' => 1,
            'KillArea' => 'Black Zone',
        ];

        $service = app(KillEventSyncService::class);
        $service->store($event, null);
        $service->store($event, null);

        $this->assertDatabaseCount('kill_event_equipment', 2);
        $duplicates = \Illuminate\Support\Facades\DB::table('kill_event_equipment')
            ->selectRaw('kill_event_id, player_role, slot, count(*) as c')
            ->groupBy('kill_event_id', 'player_role', 'slot')
            ->having('c', '>', 1)
            ->count();

        $this->assertSame(0, $duplicates);
    }

    public function test_participant_metrics_keep_the_highest_value_across_events(): void
    {
        Battle::create([
            'id' => 189000,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'timeout' => now(),
            'total_fame' => 1000,
            'total_kills' => 2,
            'events_synced_at' => now(),
        ]);

        $service = app(KillEventSyncService::class);
        $base = [
            'EventId' => 189001,
            'TimeStamp' => now()->toIso8601String(),
            'Killer' => ['Id' => 'k', 'Name' => 'K', 'GuildId' => null, 'AllianceId' => null, 'Equipment' => []],
            'Victim' => ['Id' => 'v', 'Name' => 'V', 'GuildId' => 'linhir-guild', 'AllianceId' => null, 'Equipment' => []],
            'numberOfParticipants' => 2,
            'groupMemberCount' => 1,
            'KillArea' => 'Black Zone',
        ];

        $service->store($base + ['Participants' => [[
            'Id' => 'p1', 'Name' => 'P1', 'GuildId' => 'linhir-guild', 'AllianceId' => null,
            'AverageItemPower' => 1500, 'DamageDone' => 9000, 'SupportHealingDone' => 400,
        ]]], 189000);

        $service->store(['EventId' => 189002] + $base + ['Participants' => [[
            'Id' => 'p1', 'Name' => 'P1', 'GuildId' => 'linhir-guild', 'AllianceId' => null,
            'AverageItemPower' => 0, 'DamageDone' => 0, 'SupportHealingDone' => 1200,
        ]]], 189000);

        $row = \App\Models\BattleParticipant::where('battle_id', 189000)->where('player_id', 'p1')->firstOrFail();

        $this->assertSame(1500.0, (float) $row->average_item_power);
        $this->assertSame(9000.0, (float) $row->damage_done);
        $this->assertSame(1200.0, (float) $row->support_healing_done);
    }

    public function test_victim_item_power_is_saved_even_if_missing_from_participants(): void
    {
        Battle::create([
            'id' => 189100,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'timeout' => now(),
            'total_fame' => 100,
            'total_kills' => 1,
            'events_synced_at' => now(),
        ]);

        app(KillEventSyncService::class)->store([
            'EventId' => 189101,
            'TimeStamp' => now()->toIso8601String(),
            'Killer' => [
                'Id' => 'killer-z', 'Name' => 'Killer Z', 'GuildId' => null,
                'AllianceId' => null, 'AverageItemPower' => 1304.79, 'Equipment' => [],
            ],
            'Victim' => [
                'Id' => 'victim-z', 'Name' => 'Victim Z', 'GuildId' => 'linhir-guild',
                'AllianceId' => null, 'AverageItemPower' => 1185.33, 'Equipment' => [],
            ],
            'numberOfParticipants' => 2,
            'groupMemberCount' => 1,
            'KillArea' => 'Black Zone',
            'Participants' => [],
        ], 189100);

        $victim = \App\Models\BattleParticipant::where('battle_id', 189100)
            ->where('player_id', 'victim-z')
            ->firstOrFail();

        $this->assertSame(1185.33, (float) $victim->average_item_power);
        $this->assertSame('Victim Z', $victim->player_name);
    }

    private function reequipmentOfficer(): User
    {
        $officer = User::factory()->create();
        $officer->givePermissionTo(Permission::findOrCreate('manage_reequipments', 'web'));

        return $officer;
    }

    private function createDeath(
        int $id,
        bool $synced = true,
        string $guildId = 'linhir-guild',
        bool $equipment = true
    ): KillEvent {
        $battle = Battle::create([
            'id' => $id + 10000,
            'start_time' => now()->subHour(),
            'end_time' => now(),
            'timeout' => now(),
            'total_fame' => 1000,
            'total_kills' => 1,
            'events_synced_at' => $synced ? now() : null,
        ]);

        $event = KillEvent::create([
            'id' => $id,
            'battle_id' => $battle->id,
            'timestamp' => now()->subMinutes(30),
            'killer_id' => 'killer-'.$id,
            'killer_name' => 'Killer '.$id,
            'victim_id' => 'albion-'.$id,
            'victim_name' => 'Player '.$id,
            'victim_guild_id' => $guildId,
        ]);

        if ($equipment) {
            KillEventEquipment::create([
                'kill_event_id' => $event->id,
                'player_role' => 'victim',
                'slot' => 'Head',
                'item_type' => 'T8_HEAD_CLOTH_SET1',
                'count' => 1,
                'quality' => 2,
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

    private function linkDiscordAccount(User $user, string $discordUserId): void
    {
        AuthProvider::create([
            'user_id' => $user->id,
            'provider' => 'discord',
            'nickname' => 'Officer',
            'avatar' => '',
            'provider_id' => $discordUserId,
            'token' => '',
            'login_at' => now(),
        ]);
    }
}
