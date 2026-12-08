<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Cofres\CofresManagement;
use App\Models\Cofre;
use App\Models\Edificio;
use App\Models\Guild;
use App\Models\Personaje;
use App\Models\Propiedades;
use App\Models\RevisionSalidaCofre;
use App\Models\User;
use App\Services\Cofres\CofreManagementService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CofreManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.linhir_gremio_id' => 'linhir-guild']);
        Guild::create(['id' => 'linhir-guild', 'name' => 'Linhir']);
        Storage::fake('local');
    }

    public function test_a_chest_accepts_at_most_two_active_characters(): void
    {
        $chest = $this->createChest();
        $actor = User::factory()->create();
        $first = $this->createCharacter('First');
        $second = $this->createCharacter('Second');
        $third = $this->createCharacter('Third');
        $service = app(CofreManagementService::class);

        $service->assign($chest->id, $first->id, $actor);
        $service->assign($chest->id, $second->id, $actor);

        try {
            $service->assign($chest->id, $third->id, $actor);
            $this->fail('A third active character must not be assigned to one chest.');
        } catch (DomainException $exception) {
            $this->assertSame(
                'El cofre ya tiene el máximo de dos personajes asignados.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('asignaciones_cofres', 2);
    }

    public function test_assignment_fails_closed_when_linhir_guild_is_not_configured(): void
    {
        $chest = $this->createChest();
        $character = $this->createCharacter('Unconfigured guild');
        config(['app.linhir_gremio_id' => null]);

        try {
            app(CofreManagementService::class)->assign(
                $chest->id,
                $character->id,
                User::factory()->create()
            );
            $this->fail('Assignment must be rejected when the guild ID is missing.');
        } catch (DomainException $exception) {
            $this->assertSame(
                'Solo se pueden asignar cofres a personajes activos de Linhir.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('asignaciones_cofres', 0);
    }

    public function test_read_api_returns_only_active_linhir_assignments_for_a_discord_member(): void
    {
        $chest = $this->createChest();
        $character = $this->createCharacter('Active', '123456789012345678');
        $this->createCharacter('Other member', '123456789012345679');
        $actor = User::factory()->create();
        app(CofreManagementService::class)->assign($chest->id, $character->id, $actor);
        Sanctum::actingAs(User::factory()->create(), ['read']);

        $this->getJson('/api/bot/chests/members/123456789012345678')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.character.name', 'Active')
            ->assertJsonPath('data.0.assignments.0.chest.label', 'Chest A')
            ->assertJsonPath('data.0.assignments.0.building.number', 1)
            ->assertJsonPath('data.0.assignments.0.property.name', 'Guild island');
    }

    public function test_departure_review_can_release_an_assignment_without_deleting_the_coffer(): void
    {
        $chest = $this->createChest();
        $character = $this->createCharacter('Departing member');
        $actor = User::factory()->create();
        $assignment = app(CofreManagementService::class)->assign($chest->id, $character->id, $actor);

        $character->update(['miembro' => false]);
        $review = RevisionSalidaCofre::query()->where('status', 'pending')->firstOrFail();

        app(CofreManagementService::class)->resolveDepartureReview(
            $review->id,
            'release',
            $actor,
            'Se libera la asignación.'
        );

        $releasedAssignment = $assignment->fresh();
        $this->assertNotNull($releasedAssignment->released_at);
        $this->assertDatabaseHas('asignaciones_cofres', [
            'id' => $assignment->id,
            'release_reason' => 'Se libera la asignación.',
        ]);
        $this->assertDatabaseHas('cofres', ['id' => $chest->id]);
        $this->assertDatabaseHas('edificios', ['id' => $chest->edificio_id]);
        $this->assertDatabaseHas('propiedades', ['id' => $chest->building->propiedad_id]);
        $this->assertDatabaseHas('revisiones_salida_cofres', [
            'id' => $review->id,
            'status' => 'resolved',
            'decision' => 'release',
        ]);
    }

    public function test_rejoining_cancels_the_departure_review_without_releasing_the_assignment(): void
    {
        $chest = $this->createChest();
        $character = $this->createCharacter('Returning member');
        $actor = User::factory()->create();
        $assignment = app(CofreManagementService::class)->assign($chest->id, $character->id, $actor);

        $character->update(['miembro' => false]);
        $review = RevisionSalidaCofre::query()->where('status', 'pending')->firstOrFail();
        $character->update(['miembro' => true]);

        $this->assertDatabaseHas('revisiones_salida_cofres', [
            'id' => $review->id,
            'status' => 'cancelled',
            'decision' => 'rejoined',
        ]);
        $this->assertNull($assignment->fresh()->released_at);
    }

    public function test_api_map_downloads_remain_private_and_require_read_ability(): void
    {
        $chest = $this->createChest();
        $property = $chest->building->property;
        Storage::disk('local')->put('cofres/propiedades/map.jpg', 'private map');
        $property->update(['map_image_path' => 'cofres/propiedades/map.jpg']);
        Sanctum::actingAs(User::factory()->create(), []);

        $this->get(route('api.bot.chests.properties.map', ['property' => $property->id]))
            ->assertForbidden();

        Sanctum::actingAs(User::factory()->create(), ['read']);

        $response = $this->get(route('api.bot.chests.properties.map', ['property' => $property->id]))
            ->assertOk();
        $this->assertSame('private map', file_get_contents(
            $response->baseResponse->getFile()->getPathname()
        ));
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);

        $property->update(['is_active' => false]);
        $this->get(route('api.bot.chests.properties.map', ['property' => $property->id]))
            ->assertNotFound();
    }

    public function test_management_page_is_restricted_to_chest_managers(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/cofres')
            ->assertForbidden();

        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('manage_chests', 'web'));

        $this->actingAs($manager)
            ->get('/admin/cofres')
            ->assertOk()
            ->assertSee('Propiedades registradas');
    }

    public function test_manager_can_create_a_property_building_chest_and_character_assignment(): void
    {
        $manager = User::factory()->create();
        $manager->givePermissionTo(Permission::findOrCreate('manage_chests', 'web'));
        $character = $this->createCharacter('Assigned member');

        $component = Livewire::actingAs($manager)
            ->test(CofresManagement::class)
            ->set('propertyName', 'Guild hideout')
            ->set('propertyType', 'HO')
            ->set('propertyMap', UploadedFile::fake()->create('property.jpg', 10, 'image/jpeg'))
            ->call('saveProperty')
            ->assertHasNoErrors();

        $property = Propiedades::query()->where('name', 'Guild hideout')->firstOrFail();
        $component
            ->set('selectedPropertyId', (string) $property->id)
            ->set('buildingNumber', '1')
            ->set('buildingType', 'CASA')
            ->set('buildingCapacity', '13')
            ->set('buildingMap', UploadedFile::fake()->create('building.jpg', 10, 'image/jpeg'))
            ->call('createBuilding')
            ->assertHasNoErrors();

        $building = Edificio::query()->where('propiedad_id', $property->id)->firstOrFail();
        $component
            ->call('selectBuilding', $building->id)
            ->set('chestLabel', 'Chest by entrance')
            ->call('createChest')
            ->assertHasNoErrors();

        $chest = Cofre::query()->where('edificio_id', $building->id)->firstOrFail();
        $component
            ->set("assignmentCharacterIds.{$chest->id}", (string) $character->id)
            ->call('assignCharacter', $chest->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('asignaciones_cofres', [
            'cofre_id' => $chest->id,
            'personaje_id' => $character->id,
            'assigned_by_user_id' => $manager->id,
        ]);
        Storage::disk('local')->assertExists($property->fresh()->map_image_path);
        Storage::disk('local')->assertExists($building->fresh()->chest_map_image_path);
    }

    private function createChest(): Cofre
    {
        $property = Propiedades::create([
            'name' => 'Guild island',
            'type' => 'Isla Gremial',
            'is_active' => true,
        ]);
        $building = Edificio::create([
            'propiedad_id' => $property->id,
            'numero_edificio' => 1,
            'tipo' => 'CASA',
            'capacidad_max_cofres' => 13,
            'activo' => true,
        ]);

        return Cofre::create([
            'edificio_id' => $building->id,
            'label' => 'Chest A',
            'is_active' => true,
        ]);
    }

    private function createCharacter(string $name, ?string $discordUserId = null): Personaje
    {
        return Personaje::create([
            'Name' => $name,
            'Id_albion' => 'albion-'.$name,
            'GuildId' => 'linhir-guild',
            'discord_user_id' => $discordUserId,
            'miembro' => true,
        ]);
    }
}
