<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Ctas\CompositionsList;
use App\Livewire\Modulo\Ctas\CreateCta;
use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use App\Models\CtaParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CompositionEditingTest extends TestCase
{
    use RefreshDatabase;

    public function test_editing_a_composition_hides_duplicate_roles_and_updates_the_cta_referenced_weapon(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $composition = Composition::create([
            'name' => 'Composición duplicada',
            'active' => true,
        ]);

        $referencedWeapon = CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Sanctifier',
            'sort_order' => 2,
            'active' => true,
        ]);
        $duplicateWeapon = CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => ' sanctifier ',
            'sort_order' => 3,
            'active' => true,
        ]);

        $cta = Cta::create([
            'composition_id' => $composition->id,
            'title' => 'CTA de prueba',
            'location' => 'Fort Sterling',
            'start_time' => now()->addHour(),
            'end_time' => now()->addHours(2),
            'created_by_discord_id' => 'test-user',
            'created_by_name' => 'Test User',
        ]);
        CtaParticipant::create([
            'cta_id' => $cta->id,
            'discord_user_id' => 'test-user',
            'user_name' => 'Test User',
            'composition_weapon_id' => $referencedWeapon->id,
        ]);

        Livewire::test(CompositionsList::class)
            ->call('editComposition', $composition->id)
            ->assertSet('weapons', fn (array $weapons): bool => count($weapons) === 1 && $weapons[0]['name'] === 'Sanctifier')
            ->set('weapons.0.icon', '🎯')
            ->set('description', 'Descripción actualizada')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('composition_weapons', [
            'id' => $referencedWeapon->id,
            'weapon_icon' => '🎯',
            'active' => true,
        ]);
        $this->assertDatabaseHas('composition_weapons', [
            'id' => $duplicateWeapon->id,
            'weapon_icon' => null,
            'active' => true,
        ]);
        $this->assertDatabaseCount('composition_weapons', 2);
    }

    public function test_cta_assignment_uses_one_weapon_per_duplicate_role_name(): void
    {
        $composition = Composition::create([
            'name' => 'Composición para CTA',
            'active' => true,
        ]);
        CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Sanctifier',
            'sort_order' => 0,
            'active' => true,
        ]);
        CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => ' sanctifier ',
            'sort_order' => 1,
            'active' => true,
        ]);

        Livewire::test(CreateCta::class)
            ->set('composition_id', $composition->id)
            ->assertSet('assignments', fn (array $assignments): bool => count($assignments) === 1 && array_values($assignments) === [null]);
    }

    public function test_duplicate_role_names_are_rejected_when_saving(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $composition = Composition::create([
            'name' => 'Composición válida',
            'active' => true,
        ]);
        CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Sanctifier',
            'sort_order' => 0,
            'active' => true,
        ]);

        Livewire::test(CompositionsList::class)
            ->call('editComposition', $composition->id)
            ->call('addWeaponRow')
            ->set('weapons.1.name', ' sanctifier ')
            ->call('save')
            ->assertHasErrors(['weapons.1.name']);

        $this->assertDatabaseCount('composition_weapons', 1);
    }
}
