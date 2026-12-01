<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Eventos\EventsIndex;
use App\Models\GuildEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SecretSantaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_and_preview_a_private_coffer_location_image(): void
    {
        Storage::fake('local');
        $this->fakeDiscordMembers();
        $admin = $this->createAdministrator();

        $this->actingAs($admin);
        $component = Livewire::test(EventsIndex::class)
            ->set('eventName', 'Amigo secreto')
            ->set('description', 'Entrega el regalo antes de iniciar la batalla.')
            ->set('memberSearch', 'Ana')
            ->assertSee('Ana Albion')
            ->assertDontSee('Bruno Albion')
            ->assertDontSee('Bot Discord')
            ->set('memberSearch', '')
            ->set('selectedParticipants', [$this->anaDiscordId(), $this->brunoDiscordId()])
            ->set('participantNames.'.$this->anaDiscordId(), 'Ana Albion')
            ->set('participantNames.'.$this->brunoDiscordId(), 'Bruno Albion')
            ->set('participantImages.'.$this->anaDiscordId(), UploadedFile::fake()->image('ana-cofre.png'))
            ->set('participantImages.'.$this->brunoDiscordId(), UploadedFile::fake()->image('bruno-cofre.png'))
            ->call('generate')
            ->assertHasNoErrors();

        $event = GuildEvent::firstOrFail();
        $participants = $event->participants()->orderBy('participant_name')->get();
        self::assertCount(2, $participants);
        self::assertSame('Entrega el regalo antes de iniciar la batalla.', $event->description);
        self::assertNull($participants->first()->personaje_id);
        self::assertSame('Ana Albion', $participants->first()->participant_name);
        self::assertSame('Bruno Albion', $participants->last()->participant_name);
        self::assertNotSame($participants->first()->location_image_path, $participants->last()->location_image_path);
        self::assertCount(2, $participants->pluck('share_token_hash')->unique());
        self::assertNotSame(
            $participants->first()->share_token,
            DB::table('guild_event_participants')->where('id', $participants->first()->id)->value('share_token')
        );
        Storage::disk('local')->assertExists($participants->first()->location_image_path);
        Storage::disk('local')->assertExists($participants->last()->location_image_path);

        $this->get(route('events.participant-chest-image', [
            'event' => $event,
            'participant' => $participants->first(),
        ]))->assertOk();
    }

    public function test_sorteo_requires_an_individual_coffer_image_for_each_participant(): void
    {
        Storage::fake('local');
        $this->fakeDiscordMembers();
        $admin = $this->createAdministrator();

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->set('description', 'Instrucciones del evento.')
            ->set('selectedParticipants', [$this->anaDiscordId(), $this->brunoDiscordId()])
            ->set('participantNames.'.$this->anaDiscordId(), 'Ana')
            ->set('participantNames.'.$this->brunoDiscordId(), 'Bruno')
            ->set('participantImages.'.$this->anaDiscordId(), UploadedFile::fake()->image('ana.png'))
            ->call('generate')
            ->assertHasErrors(['participantImages.'.$this->brunoDiscordId() => 'required']);

        $this->assertDatabaseCount('guild_events', 0);
    }

    private function createAdministrator(): User
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);

        return $admin;
    }

    private function fakeDiscordMembers(): void
    {
        config([
            'services.discord.bot_token' => 'test-token',
            'services.discord.servidor_discord_linhir' => 'test-guild',
        ]);
        Cache::forget('discord_guild_all_members_v2_test-guild');
        Http::fake([
            'https://discord.com/api/v10/guilds/test-guild/members*' => Http::response([
                ['user' => ['id' => $this->anaDiscordId(), 'username' => 'ana_user', 'bot' => false], 'nick' => 'Ana Albion'],
                ['user' => ['id' => $this->brunoDiscordId(), 'username' => 'bruno_user', 'bot' => false], 'nick' => 'Bruno Albion'],
                ['user' => ['id' => '900000000000000003', 'username' => 'bot_user', 'bot' => true], 'nick' => 'Bot Discord'],
            ], 200),
        ]);
    }

    private function anaDiscordId(): string
    {
        return '900000000000000001';
    }

    private function brunoDiscordId(): string
    {
        return '900000000000000002';
    }
}
