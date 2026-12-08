<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Aliados\AlliancesIndex;
use App\Livewire\Panel;
use App\Models\User;
use App\Services\Albion\GuildLookupService;
use App\Services\Discord\DiscordRoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class WebDataIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guild_lookup_rejects_an_empty_id_from_albion(): void
    {
        Http::fake([
            '*' => Http::response(['Id' => '', 'Name' => 'Gremio inválido'], 200),
        ]);

        $guild = app(GuildLookupService::class)->findById('empty-id-response');

        $this->assertNull($guild);
    }

    public function test_panel_renders_when_optional_gold_and_character_data_are_missing(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(Panel::class)
            ->assertSee('Perfiles')
            ->assertSee('Sin datos de oro');
    }

    public function test_allied_guild_is_not_saved_when_albion_returns_a_null_guild_id(): void
    {
        Http::fake();

        $lookup = Mockery::mock(GuildLookupService::class);
        $lookup->shouldReceive('findById')
            ->once()
            ->with('invalid-guild-id')
            ->andReturn(['id' => null, 'name' => 'Gremio inválido']);
        $this->app->instance(GuildLookupService::class, $lookup);

        $discord = Mockery::mock(DiscordRoleService::class);
        $discord->shouldReceive('listRoles')->andReturn([]);
        $this->app->instance(DiscordRoleService::class, $discord);

        $this->actingAs(User::factory()->create());

        Livewire::test(AlliancesIndex::class)
            ->call('newGuild')
            ->set('guild_id', 'invalid-guild-id')
            ->set('guild_name', 'Gremio inválido')
            ->set('tag', 'TEST')
            ->set('color', '#123456')
            ->set('discord_role_id', 'discord-role-id')
            ->call('save')
            ->assertSet('errorMessage', 'Gremio no encontrado en Albion o la API no está disponible.');

        $this->assertDatabaseCount('allied_guilds', 0);
    }
}
