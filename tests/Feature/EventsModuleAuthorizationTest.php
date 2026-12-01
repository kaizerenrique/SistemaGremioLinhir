<?php

namespace Tests\Feature;

use App\Jobs\SendSecretSantaMessages;
use App\Livewire\Modulo\Eventos\EventsIndex;
use App\Models\GuildEvent;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EventsModuleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_authenticated_users_cannot_access_the_events_module(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('events.index'))
            ->assertForbidden();
    }

    public function test_administrators_can_access_the_events_module(): void
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->get(route('events.index'))
            ->assertOk();
    }

    public function test_administrator_can_cancel_a_draft_without_deleting_its_record(): void
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);
        $event = GuildEvent::create([
            'name' => 'Borrador de prueba',
            'location_image_path' => 'secret-santa/test.png',
        ]);

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->call('cancelDraft', $event->id)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('guild_events', [
            'id' => $event->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_administrator_can_delete_an_event_and_its_private_images(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('secret-santa/event.png', 'event image');
        Storage::disk('local')->put('secret-santa/participant.png', 'participant image');

        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);
        $event = GuildEvent::create([
            'name' => 'Evento para eliminar',
            'location_image_path' => 'secret-santa/event.png',
        ]);
        $event->participants()->create([
            'participant_name' => 'Ana',
            'recipient_name' => 'Bruno',
            'participant_discord_user_id' => 'discord-ana',
            'recipient_discord_user_id' => 'discord-bruno',
            'location_image_path' => 'secret-santa/participant.png',
        ]);

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->call('review', $event->id)
            ->call('deleteEvent', $event->id)
            ->assertSet('previewEventId', null)
            ->assertDispatched('notify');

        $this->assertDatabaseMissing('guild_events', ['id' => $event->id]);
        $this->assertDatabaseMissing('guild_event_participants', ['guild_event_id' => $event->id]);
        Storage::disk('local')->assertMissing('secret-santa/event.png');
        Storage::disk('local')->assertMissing('secret-santa/participant.png');
    }

    public function test_administrator_cannot_delete_an_event_while_messages_are_sending(): void
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);
        $sendingEvent = GuildEvent::create([
            'name' => 'Evento en envío',
            'status' => 'sending',
        ]);
        $notificationEvent = GuildEvent::create([
            'name' => 'Evento notificando al administrador',
            'status' => 'completed',
            'admin_notification_status' => 'sending',
        ]);

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->call('deleteEvent', $sendingEvent->id)
            ->assertDispatched('notify')
            ->call('deleteEvent', $notificationEvent->id)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('guild_events', ['id' => $sendingEvent->id]);
        $this->assertDatabaseHas('guild_events', ['id' => $notificationEvent->id]);
    }

    public function test_administrator_can_find_old_events_on_paginated_history(): void
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);
        $oldDate = now()->subYear();
        $oldEvent = GuildEvent::create(['name' => 'Evento antiguo']);
        $oldEvent->forceFill(['created_at' => $oldDate])->save();
        for ($index = 1; $index <= 20; $index++) {
            $event = GuildEvent::create(['name' => "Evento reciente {$index}"]);
            $event->forceFill(['created_at' => now()->addSeconds($index)])->save();
        }

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->assertDontSee('Evento antiguo')
            ->call('gotoPage', 2)
            ->assertSee('Evento antiguo');
    }

    public function test_participant_messages_can_be_queued_without_discord_linked_to_admin(): void
    {
        Queue::fake();
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);
        $event = GuildEvent::create(['name' => 'Evento sin enlace de administrador']);
        $event->participants()->create([
            'participant_name' => 'Ana',
            'recipient_name' => 'Bruno',
            'participant_discord_user_id' => 'discord-ana',
            'recipient_discord_user_id' => 'discord-bruno',
        ]);

        $this->actingAs($admin);
        Livewire::test(EventsIndex::class)
            ->call('review', $event->id)
            ->set('draftDescription', 'Instrucciones del evento.')
            ->call('saveDraftDescription', $event->id)
            ->call('send', $event->id)
            ->assertDispatched('notify');

        Queue::assertPushed(SendSecretSantaMessages::class);
        $this->assertDatabaseHas('guild_events', [
            'id' => $event->id,
            'status' => 'sending',
            'admin_discord_user_id' => null,
        ]);
    }

    public function test_regular_users_cannot_access_a_coffer_location_image(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $event = GuildEvent::create([
            'name' => 'Evento privado',
            'location_image_path' => 'secret-santa/private.png',
        ]);

        $this->actingAs($user)
            ->get(route('events.chest-image', $event))
            ->assertForbidden();
    }

    public function test_regular_users_cannot_access_an_individual_coffer_image(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $event = GuildEvent::create(['name' => 'Evento privado']);
        $participant = $event->participants()->create([
            'participant_name' => 'Participante',
            'recipient_name' => 'Amigo secreto',
            'participant_discord_user_id' => 'discord-participant',
            'recipient_discord_user_id' => 'discord-recipient',
            'location_image_path' => 'secret-santa/private.png',
        ]);

        $this->actingAs($user)
            ->get(route('events.participant-chest-image', [
                'event' => $event,
                'participant' => $participant,
            ]))
            ->assertForbidden();
    }
}
