<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Admin\CtaCompositionCleanup;
use App\Models\Activity;
use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use App\Models\CtaParticipant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminCtaCompositionCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_the_configuration_page_or_component(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('admin.configuraciones'))
            ->assertForbidden();

        Livewire::test(CtaCompositionCleanup::class)
            ->assertForbidden();
    }

    public function test_administrator_can_open_the_configuration_page(): void
    {
        $admin = $this->createAdministrator();

        $this->actingAs($admin)
            ->get(route('admin.configuraciones'))
            ->assertOk()
            ->assertSee('Limpieza de CTAs y composiciones');
    }

    public function test_cleanup_requires_the_exact_confirmation_phrase(): void
    {
        $admin = $this->createAdministrator();
        $composition = Composition::create([
            'name' => 'Composition to keep',
            'active' => true,
        ]);
        $this->actingAs($admin);

        Livewire::test(CtaCompositionCleanup::class)
            ->call('beginCleanup')
            ->set('confirmationText', 'BORRAR')
            ->call('cleanup')
            ->assertHasErrors('confirmationText');

        $this->assertDatabaseHas('compositions', ['id' => $composition->id]);
    }

    public function test_cleanup_aborts_if_data_changed_after_preview(): void
    {
        $admin = $this->createAdministrator();
        $composition = Composition::create([
            'name' => 'Composition added before preview',
            'active' => true,
        ]);
        $this->actingAs($admin);

        $component = Livewire::test(CtaCompositionCleanup::class)
            ->call('beginCleanup');

        Cta::create([
            'composition_id' => $composition->id,
            'title' => 'CTA added after preview',
            'location' => 'Fort Sterling',
            'start_time' => now()->addHour(),
            'end_time' => now()->addHours(2),
            'created_by_discord_id' => 'discord-admin',
            'created_by_name' => 'Admin',
        ]);

        $component
            ->set('confirmationText', 'BORRAR TODO')
            ->call('cleanup')
            ->assertSet('showConfirmation', false)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('compositions', ['id' => $composition->id]);
        $this->assertDatabaseCount('ctas', 1);
    }

    public function test_cleanup_deletes_ctas_participants_compositions_and_weapons_but_preserves_activities(): void
    {
        $admin = $this->createAdministrator();
        [$composition, $weapon, $cta, $participant, $activity] = $this->createLinkedCtaData();
        $this->actingAs($admin);

        Livewire::test(CtaCompositionCleanup::class)
            ->call('beginCleanup')
            ->set('confirmationText', 'BORRAR TODO')
            ->call('cleanup')
            ->assertSet('showConfirmation', false)
            ->assertDispatched('notify');

        $this->assertDatabaseMissing('ctas', ['id' => $cta->id]);
        $this->assertDatabaseMissing('cta_participants', ['id' => $participant->id]);
        $this->assertDatabaseMissing('compositions', ['id' => $composition->id]);
        $this->assertDatabaseMissing('composition_weapons', ['id' => $weapon->id]);
        $this->assertDatabaseHas('activities', [
            'id' => $activity->id,
            'cta_id' => null,
        ]);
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

    private function createLinkedCtaData(): array
    {
        $composition = Composition::create([
            'name' => 'Composition to delete',
            'active' => true,
        ]);
        $weapon = CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Weapon to delete',
            'sort_order' => 0,
            'active' => true,
        ]);
        $cta = Cta::create([
            'composition_id' => $composition->id,
            'title' => 'CTA to delete',
            'location' => 'Fort Sterling',
            'start_time' => now()->addHour(),
            'end_time' => now()->addHours(2),
            'created_by_discord_id' => 'discord-creator',
            'created_by_name' => 'Creator',
        ]);
        $participant = CtaParticipant::create([
            'cta_id' => $cta->id,
            'discord_user_id' => 'discord-participant',
            'user_name' => 'Participant',
            'composition_weapon_id' => $weapon->id,
        ]);
        $activity = Activity::create([
            'cta_id' => $cta->id,
            'name' => 'Financial activity to preserve',
            'start_time' => now()->subHours(2),
            'end_time' => now()->subHour(),
            'registered_by_discord_id' => 'discord-creator',
            'registered_by_name' => 'Creator',
        ]);

        return [$composition, $weapon, $cta, $participant, $activity];
    }
}
