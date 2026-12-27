<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Ctas\CreateCta;
use App\Livewire\Modulo\Ctas\CtaShow;
use App\Models\AlliedGuild;
use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use App\Models\CtaParticipant;
use App\Models\Personaje;
use App\Models\User;
use App\Services\Guild\CtaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CtaAlliedAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_assigns_an_allied_character_to_a_weapon(): void
    {
        [$cta, $weapon] = $this->cta();
        $aliado = $this->aliado();

        $participant = app(CtaService::class)->assignWeapon($cta, $weapon->id, $aliado->id, 'Tester');

        $this->assertSame($aliado->id, $participant->personaje_id);
        $this->assertSame('discord-aliado', $participant->discord_user_id);
        $this->assertSame('confirmed', $participant->status);
        $this->assertDatabaseHas('cta_participants', [
            'cta_id' => $cta->id,
            'personaje_id' => $aliado->id,
            'composition_weapon_id' => $weapon->id,
        ]);
    }

    public function test_service_rejects_characters_that_are_not_member_or_allied(): void
    {
        [$cta, $weapon] = $this->cta();

        $sinGremio = Personaje::create([
            'Name' => 'Ex Linhir',
            'Id_albion' => 'albion-ex',
            'miembro' => false,
            'discord_user_id' => 'discord-ex',
        ]);

        $this->expectException(ValidationException::class);
        app(CtaService::class)->assignWeapon($cta, $weapon->id, $sinGremio->id, 'Tester');
    }

    public function test_service_still_requires_linked_discord(): void
    {
        [$cta, $weapon] = $this->cta();

        $aliadoSinDiscord = Personaje::create([
            'Name' => 'Aliado sin discord',
            'Id_albion' => 'albion-sin-discord',
            'miembro' => false,
            'allied_guild_id' => $this->alliedGuild()->id,
        ]);

        $this->expectException(ValidationException::class);
        app(CtaService::class)->assignWeapon($cta, $weapon->id, $aliadoSinDiscord->id, 'Tester');
    }

    public function test_assign_modal_lists_members_and_allies_only(): void
    {
        [$cta] = $this->cta();

        $miembro = Personaje::create([
            'Name' => 'Miembro Linhir',
            'Id_albion' => 'albion-miembro',
            'miembro' => true,
            'discord_user_id' => 'discord-miembro',
        ]);
        $aliado = $this->aliado();
        Personaje::create([
            'Name' => 'Ex Gremio',
            'Id_albion' => 'albion-ex',
            'miembro' => false,
            'discord_user_id' => 'discord-ex',
        ]);
        Personaje::create([
            'Name' => 'Miembro sin discord',
            'Id_albion' => 'albion-sin-discord',
            'miembro' => true,
        ]);

        $filtrados = Livewire::test(CtaShow::class, ['id' => $cta->id])
            ->viewData('personajesFiltrados');

        $nombres = $filtrados->pluck('Name')->all();

        $this->assertContains($miembro->Name, $nombres);
        $this->assertContains($aliado->Name, $nombres);
        $this->assertNotContains('Ex Gremio', $nombres);
        $this->assertNotContains('Miembro sin discord', $nombres);

        $this->assertSame('Linhir', $filtrados->firstWhere('Name', $miembro->Name)->gremio_cta);
        $this->assertSame('GA', $filtrados->firstWhere('Name', $aliado->Name)->gremio_cta);
    }

    public function test_assign_modal_can_assign_an_allied_character(): void
    {
        $this->actingAs(User::factory()->create());

        [$cta, $weapon] = $this->cta();
        $aliado = $this->aliado();

        Livewire::test(CtaShow::class, ['id' => $cta->id])
            ->call('openAssignModal', $weapon->id)
            ->call('assignPersonaje', $aliado->id)
            ->assertHasNoErrors();

        $this->assertSame(
            $aliado->Name,
            CtaParticipant::where('cta_id', $cta->id)->value('user_name')
        );
    }

    public function test_former_member_of_linhir_is_not_offered_as_ally(): void
    {
        [$cta] = $this->cta();

        $linhir = AlliedGuild::create([
            'guild_id' => 'linhir-guild-id',
            'guild_name' => 'Linhir',
            'tag' => '[LH]',
            'active' => true,
        ]);

        config(['app.linhir_gremio_id' => 'linhir-guild-id']);

        Personaje::create([
            'Name' => 'Ex Linhir con registro viejo',
            'Id_albion' => 'albion-ex-lh',
            'miembro' => false,
            'allied_guild_id' => $linhir->id,
            'discord_user_id' => 'discord-ex-lh',
        ]);

        $nombres = Livewire::test(CtaShow::class, ['id' => $cta->id])
            ->viewData('personajesFiltrados')
            ->pluck('Name')
            ->all();

        $this->assertNotContains('Ex Linhir con registro viejo', $nombres);
    }

    public function test_create_cta_form_lists_allies_and_saves_them(): void
    {
        $this->actingAs(User::factory()->create());

        $composition = Composition::create([
            'name' => 'Composición creación',
            'active' => true,
        ]);

        $weapon = CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Sanctifier',
            'sort_order' => 0,
            'active' => true,
        ]);

        $aliado = $this->aliado();

        $component = Livewire::test(CreateCta::class)
            ->set('composition_id', $composition->id)
            ->assertSee($aliado->Name);

        $component
            ->set('title', 'CTA con aliado')
            ->set('location', 'Fort Sterling')
            ->set('start_time', now()->addHour()->format('Y-m-d\TH:i'))
            ->set('end_time', now()->addHours(2)->format('Y-m-d\TH:i'))
            ->set("assignments.{$weapon->id}", $aliado->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('cta_participants', [
            'personaje_id' => $aliado->id,
            'composition_weapon_id' => $weapon->id,
            'discord_user_id' => 'discord-aliado',
        ]);
    }

    private function cta(): array
    {
        $composition = Composition::create([
            'name' => 'Composición aliados',
            'active' => true,
        ]);

        $weapon = CompositionWeapon::create([
            'composition_id' => $composition->id,
            'weapon_name' => 'Sanctifier',
            'sort_order' => 0,
            'active' => true,
        ]);

        $cta = Cta::create([
            'composition_id' => $composition->id,
            'title' => 'CTA con aliados',
            'location' => 'Fort Sterling',
            'visibility' => 'alliance',
            'status' => 'scheduled',
            'start_time' => now()->addHour(),
            'end_time' => now()->addHours(2),
            'created_by_discord_id' => 'tester',
            'created_by_name' => 'Tester',
        ]);

        return [$cta, $weapon];
    }

    private function alliedGuild(): AlliedGuild
    {
        return AlliedGuild::firstOrCreate(
            ['guild_id' => 'alianza-1'],
            ['guild_name' => 'El gremio aliado', 'tag' => 'GA', 'active' => true]
        );
    }

    private function aliado(): Personaje
    {
        return Personaje::create([
            'Name' => 'Aliado Uno',
            'Id_albion' => 'albion-aliado',
            'miembro' => false,
            'allied_guild_id' => $this->alliedGuild()->id,
            'discord_user_id' => 'discord-aliado',
        ]);
    }
}
