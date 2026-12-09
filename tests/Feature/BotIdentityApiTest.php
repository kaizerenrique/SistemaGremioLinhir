<?php

namespace Tests\Feature;

use App\Models\AlliedGuild;
use App\Models\BancoGremial;
use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use App\Models\Personaje;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BotIdentityApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(User::factory()->create(), ['read']);
    }

    public function test_allied_guild_endpoint_returns_only_active_configured_guilds(): void
    {
        AlliedGuild::create([
            'guild_id' => 'active-guild',
            'guild_name' => 'Active Guild',
            'tag' => 'AG',
            'discord_role_id' => 'role-1',
            'active' => true,
        ]);
        AlliedGuild::create([
            'guild_id' => 'inactive-guild',
            'guild_name' => 'Inactive Guild',
            'tag' => 'IG',
            'discord_role_id' => 'role-2',
            'active' => false,
        ]);
        AlliedGuild::create([
            'guild_id' => 'unconfigured-guild',
            'guild_name' => 'Unconfigured Guild',
            'active' => true,
        ]);

        $this->getJson('/api/bot/allied-guilds')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'guilds')
            ->assertJsonPath('guilds.0.guild_id', 'active-guild');
    }

    public function test_allied_guild_endpoint_excludes_linhir_itself(): void
    {
        config(['app.linhir_gremio_id' => 'linhir-guild']);

        AlliedGuild::create([
            'guild_id' => 'linhir-guild',
            'guild_name' => 'Linhir',
            'tag' => 'LH',
            'discord_role_id' => 'role-linhir',
            'active' => true,
        ]);
        AlliedGuild::create([
            'guild_id' => 'allied-guild',
            'guild_name' => 'Allied Guild',
            'tag' => 'AG',
            'discord_role_id' => 'role-allied',
            'active' => true,
        ]);

        $this->getJson('/api/bot/allied-guilds')
            ->assertOk()
            ->assertJsonCount(1, 'guilds')
            ->assertJsonPath('guilds.0.guild_id', 'allied-guild');
    }

    public function test_linhir_row_is_not_used_as_allied_fallback_decision(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
        config(['app.linhir_gremio_id' => 'linhir-guild']);

        $linhirRow = AlliedGuild::create([
            'guild_id' => 'linhir-guild',
            'guild_name' => 'Linhir',
            'tag' => 'LH',
            'discord_role_id' => 'role-linhir',
            'active' => true,
        ]);

        Personaje::create([
            'Name' => 'Stale Link',
            'Id_albion' => 'albion-stale',
            'GuildId' => 'external-guild',
            'miembro' => false,
            'allied_guild_id' => $linhirRow->id,
            'discord_user_id' => 'discord-multi',
        ]);

        Http::fake([
            '*' => Http::response([
                'players' => [[
                    'id' => 'albion-new-alt',
                    'name' => 'New Alt',
                    'guild_id' => 'external-guild',
                    'guild_name' => 'External Guild',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/bot/register-character', [
            'character_name' => 'New Alt',
            'discord_user_id' => 'discord-multi',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('decision', 'public')
            ->assertJsonPath('allied_guild', null);
    }

    public function test_members_endpoint_returns_member_and_discord_link_counts(): void
    {
        config(['app.linhir_gremio_id' => 'linhir-guild']);

        $alliedGuild = AlliedGuild::create([
            'guild_id' => 'allied-guild',
            'guild_name' => 'Allied Guild',
            'tag' => 'AG',
            'discord_role_id' => 'role-1',
            'active' => true,
        ]);

        Personaje::create([
            'Name' => 'Linked Member',
            'Id_albion' => 'albion-1',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
            'discord_user_id' => 'discord-1',
            'allied_guild_id' => $alliedGuild->id,
        ]);
        Personaje::create([
            'Name' => 'Unlinked Member',
            'Id_albion' => 'albion-2',
            'GuildId' => 'linhir-guild',
            'miembro' => true,
        ]);
        Personaje::create([
            'Name' => 'Former Member',
            'Id_albion' => 'albion-3',
            'GuildId' => 'other-guild',
            'miembro' => false,
            'discord_user_id' => 'discord-2',
        ]);

        $this->getJson('/api/bot/members')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('guild_id', 'linhir-guild')
            ->assertJsonPath('totals.guild_members', 2)
            ->assertJsonPath('totals.linked_total', 2)
            ->assertJsonPath('totals.guild_registered', 1)
            ->assertJsonPath('totals.guild_unregistered', 1)
            ->assertJsonPath('guild_registered.0.allied_guild.tag', 'AG');
    }

    public function test_balance_endpoint_returns_personal_income_expense_and_balance(): void
    {
        $personaje = Personaje::create([
            'Name' => 'Bank Member',
            'Id_albion' => 'albion-bank-member',
            'discord_user_id' => 'discord-bank-member',
        ]);

        BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'ingreso',
            'monto' => 1000,
            'concepto' => 'Deposit',
        ]);
        BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'egreso',
            'monto' => 250,
            'concepto' => 'Withdrawal',
        ]);

        $this->getJson('/api/bot/members/discord-bank-member/balance')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('personaje_name', 'Bank Member')
            ->assertJsonPath('ingresos', 1000)
            ->assertJsonPath('egresos', 250)
            ->assertJsonPath('balance', 750);
    }

    public function test_balance_endpoint_returns_a_business_error_when_user_has_no_linked_character(): void
    {
        $this->getJson('/api/bot/members/unlinked-user/balance')
            ->assertOk()
            ->assertJsonPath('success', false);
    }

    public function test_search_character_endpoint_returns_normalized_player_fields(): void
    {
        Http::fake([
            '*' => Http::response([
                'players' => [
                    [
                        'Id' => 'albion-player-1',
                        'Name' => 'Player One',
                        'GuildName' => 'Guild One',
                        'KillFame' => 1200,
                    ],
                    [
                        'id' => 'albion-player-2',
                        'name' => 'Player Two',
                        'guild_name' => 'Guild Two',
                        'kill_fame' => 3400,
                    ],
                    ['Name' => 'Malformed result'],
                ],
            ], 200),
        ]);

        $this->postJson('/api/bot/search-character', ['character_name' => 'Player'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'players')
            ->assertJsonPath('players.0.id', 'albion-player-1')
            ->assertJsonPath('players.0.name', 'Player One')
            ->assertJsonPath('players.0.guild_name', 'Guild One')
            ->assertJsonPath('players.0.kill_fame', 1200)
            ->assertJsonPath('players.1.id', 'albion-player-2');
    }

    public function test_search_character_endpoint_reports_albion_unavailability(): void
    {
        Http::fake(['*' => Http::response([], 503)]);

        $this->postJson('/api/bot/search-character', ['character_name' => 'Player'])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_register_character_accepts_array_results_from_albion(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
        config(['app.linhir_gremio_id' => 'linhir-guild']);

        Http::fake([
            '*' => Http::response([
                'players' => [[
                    'id' => 'albion-player-3',
                    'name' => 'Exact Player',
                    'guild_id' => 'linhir-guild',
                    'guild_name' => 'Linhir',
                ]],
            ], 200),
        ]);

        $this->postJson('/api/bot/register-character', [
            'character_name' => 'Exact Player',
            'discord_user_id' => 'discord-player-3',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('character.id', 'albion-player-3')
            ->assertJsonPath('character.name', 'Exact Player');

        $this->assertDatabaseHas('personajes', [
            'Id_albion' => 'albion-player-3',
            'discord_user_id' => 'discord-player-3',
            'miembro' => true,
        ]);
    }

    public function test_register_character_returns_service_unavailable_when_albion_search_fails(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
        Http::fake(['*' => Http::response([], 503)]);

        $this->postJson('/api/bot/register-character', [
            'character_name' => 'Unavailable Player',
            'discord_user_id' => 'discord-unavailable',
        ])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_read_only_bot_token_cannot_call_mutating_identity_endpoint(): void
    {
        $this->postJson('/api/bot/register-character', [
            'character_name' => 'Player',
            'discord_user_id' => 'discord-player',
        ])->assertForbidden();
    }

    public function test_pending_cta_announcements_include_active_composition_weapons(): void
    {
        $composition = Composition::create([
            'name' => 'CTA composition',
            'active' => true,
        ]);
        CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Active weapon',
            'sort_order' => 0,
            'active' => true,
        ]);
        CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Retired weapon',
            'sort_order' => 1,
            'active' => false,
        ]);
        Cta::create([
            'composition_id' => $composition->id,
            'title' => 'Scheduled CTA',
            'location' => 'Fort Sterling',
            'start_time' => now()->addHour(),
            'end_time' => now()->addHours(2),
            'announce_at' => now()->subMinute(),
            'created_by_discord_id' => 'discord-creator',
            'created_by_name' => 'Creator',
        ]);

        $this->getJson('/api/bot/ctas/pending-announcements')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ctas.0.composition.weapons.0.weapon_name', 'Active weapon')
            ->assertJsonCount(1, 'ctas.0.composition.weapons');
    }
}
