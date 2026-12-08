<?php

namespace App\Livewire\Modulo\Cofres;

use App\Models\Cofre;
use App\Models\Edificio;
use App\Models\Personaje;
use App\Models\Propiedades;
use App\Services\Cofres\CofreAccess;
use App\Services\Cofres\CofreManagementService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

class CofresManagement extends Component
{
    use WithFileUploads;

    public string $propertyName = '';

    public string $propertyType = 'HO';

    public string $propertyDescription = '';

    public string $propertyOwnerId = '';

    public string $editingPropertyId = '';

    public $propertyMap;

    public string $selectedPropertyId = '';

    public string $buildingNumber = '';

    public string $buildingName = '';

    public string $buildingType = 'CASA';

    public string $buildingCapacity = '13';

    public string $buildingDescription = '';

    public string $editingBuildingId = '';

    public $buildingMap;

    public string $selectedBuildingId = '';

    public string $chestLabel = '';

    public string $chestLocation = '';

    public string $editingChestId = '';

    public array $assignmentCharacterIds = [];

    public array $releaseReasons = [];

    public function mount(): void
    {
        $this->authorizeManager();
    }

    public function render()
    {
        $this->authorizeManager();

        $properties = Propiedades::query()
            ->with([
                'ownerCharacter',
                'buildings.chests.activeAssignments.character',
                'buildings.chests.activeAssignments.reviews',
                'buildings.chests.activeAssignments.events',
            ])
            ->orderBy('name')
            ->get();

        $guildId = config('app.linhir_gremio_id');
        $characters = $guildId
            ? Personaje::query()
                ->where('GuildId', $guildId)
                ->where('miembro', true)
                ->orderBy('Name')
                ->get(['id', 'Name', 'Id_albion'])
            : collect();

        $pendingReviews = app(CofreManagementService::class)->pendingDepartureReviews();

        return view('livewire.modulo.cofres.cofres-management', [
            'properties' => $properties,
            'characters' => $characters,
            'pendingReviews' => $pendingReviews,
            'guildConfigured' => (bool) config('app.linhir_gremio_id'),
        ]);
    }

    public function saveProperty(): void
    {
        $this->authorizeManager();
        $allowedPropertyTypes = ['Isla Gremial', 'Isla Personal', 'HO'];
        if (
            $this->editingPropertyId !== ''
            && Propiedades::query()->whereKey($this->editingPropertyId)->value('type') === 'HQ'
        ) {
            $allowedPropertyTypes[] = 'HQ';
        }

        $rules = [
            'propertyName' => 'required|string|max:255',
            'propertyType' => ['required', Rule::in($allowedPropertyTypes)],
            'propertyDescription' => 'nullable|string|max:2000',
            'propertyOwnerId' => $this->propertyType === 'Isla Personal'
                ? 'required|exists:personajes,id'
                : 'nullable',
            'propertyMap' => ($this->editingPropertyId === '' ? 'required' : 'nullable')
                .'|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];

        $this->validate($rules);

        $property = $this->editingPropertyId !== ''
            ? Propiedades::query()->findOrFail($this->editingPropertyId)
            : null;
        $oldImagePath = $property?->map_image_path;
        $newImagePath = $this->propertyMap?->store('cofres/propiedades', 'local');

        try {
            $property ??= new Propiedades;
            $property->fill([
                'name' => trim($this->propertyName),
                'type' => $this->propertyType,
                'description' => trim($this->propertyDescription) ?: null,
                'owner_personaje_id' => $this->propertyType === 'Isla Personal'
                    ? (int) $this->propertyOwnerId
                    : null,
            ]);

            if (! $property->exists) {
                $property->is_active = true;
            }

            if ($newImagePath) {
                $property->map_image_path = $newImagePath;
            }

            $property->save();
        } catch (Throwable $exception) {
            if ($newImagePath) {
                Storage::disk('local')->delete($newImagePath);
            }

            throw $exception;
        }

        if ($newImagePath && $oldImagePath) {
            Storage::disk('local')->delete($oldImagePath);
        }

        $this->selectedPropertyId = (string) $property->id;
        $this->resetPropertyForm();
        $this->dispatch('notify', ['message' => 'Propiedad guardada.', 'type' => 'success']);
    }

    public function editProperty(int $propertyId): void
    {
        $this->authorizeManager();

        $property = Propiedades::query()->findOrFail($propertyId);
        $this->editingPropertyId = (string) $property->id;
        $this->propertyName = $property->name;
        $this->propertyType = $property->type;
        $this->propertyDescription = $property->description ?? '';
        $this->propertyOwnerId = (string) ($property->owner_personaje_id ?? '');
        $this->selectedPropertyId = (string) $property->id;
        $this->reset('propertyMap');
        $this->resetValidation();
    }

    public function toggleProperty(int $propertyId): void
    {
        $this->authorizeManager();

        $property = Propiedades::query()->findOrFail($propertyId);
        $property->update(['is_active' => ! $property->is_active]);

        $this->dispatch('notify', [
            'message' => $property->is_active ? 'Propiedad activada.' : 'Propiedad desactivada.',
            'type' => 'success',
        ]);
    }

    public function createBuilding(): void
    {
        $this->authorizeManager();
        $building = $this->editingBuildingId !== ''
            ? Edificio::query()
                ->where('propiedad_id', $this->selectedPropertyId)
                ->findOrFail($this->editingBuildingId)
            : null;

        $this->validate([
            'selectedPropertyId' => 'required|exists:propiedades,id',
            'buildingNumber' => 'required|integer|min:1|max:999',
            'buildingName' => 'nullable|string|max:255',
            'buildingType' => ['required', Rule::in(['CASA', 'Crafteo', 'Refinamiento', 'OTRO'])],
            'buildingCapacity' => 'required|integer|min:1|max:200',
            'buildingDescription' => 'nullable|string|max:2000',
            'buildingMap' => ($building ? 'nullable' : 'required').'|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $property = Propiedades::query()->findOrFail($this->selectedPropertyId);
        if (! $property->is_active) {
            $this->addError('selectedPropertyId', 'Activa la propiedad antes de agregar edificios.');

            return;
        }

        $oldImagePath = $building?->chest_map_image_path;
        $imagePath = $this->buildingMap?->store('cofres/edificios', 'local');

        try {
            $building ??= new Edificio;
            $building->fill([
                'propiedad_id' => $property->id,
                'numero_edificio' => (int) $this->buildingNumber,
                'nombre' => trim($this->buildingName) ?: null,
                'tipo' => $this->buildingType,
                'capacidad_max_cofres' => (int) $this->buildingCapacity,
                'descripcion_posicion' => trim($this->buildingDescription) ?: null,
            ]);

            if (! $building->exists) {
                $building->activo = true;
            }
            if ($imagePath) {
                $building->chest_map_image_path = $imagePath;
            }

            $building->save();
        } catch (Throwable $exception) {
            if ($imagePath) {
                Storage::disk('local')->delete($imagePath);
            }
            throw $exception;
        }

        if ($imagePath && $oldImagePath) {
            Storage::disk('local')->delete($oldImagePath);
        }

        $this->selectedBuildingId = '';
        $this->resetBuildingForm();
        $this->resetValidation();
        $this->dispatch('notify', [
            'message' => 'Edificio guardado con su mapa de cofres.',
            'type' => 'success',
        ]);
    }

    public function editBuilding(int $buildingId): void
    {
        $this->authorizeManager();

        $building = Edificio::query()
            ->where('propiedad_id', $this->selectedPropertyId)
            ->findOrFail($buildingId);
        $this->editingBuildingId = (string) $building->id;
        $this->buildingNumber = (string) $building->numero_edificio;
        $this->buildingName = $building->nombre ?? '';
        $this->buildingType = $building->tipo;
        $this->buildingCapacity = (string) $building->capacidad_max_cofres;
        $this->buildingDescription = $building->descripcion_posicion ?? '';
        $this->reset('buildingMap');
        $this->resetValidation();
    }

    public function cancelBuildingEdit(): void
    {
        $this->resetBuildingForm();
        $this->resetValidation();
    }

    public function toggleBuilding(int $buildingId): void
    {
        $this->authorizeManager();

        $building = Edificio::query()->findOrFail($buildingId);
        $building->update(['activo' => ! $building->activo]);

        $this->dispatch('notify', [
            'message' => $building->activo ? 'Edificio activado.' : 'Edificio desactivado.',
            'type' => 'success',
        ]);
    }

    public function selectBuilding(int $buildingId): void
    {
        $this->authorizeManager();

        Edificio::query()
            ->where('propiedad_id', $this->selectedPropertyId)
            ->findOrFail($buildingId);

        $this->selectedBuildingId = (string) $buildingId;
        $this->reset('chestLabel', 'chestLocation');
        $this->resetValidation();
    }

    public function createChest(): void
    {
        $this->authorizeManager();
        $this->validate([
            'selectedPropertyId' => 'required|exists:propiedades,id',
            'selectedBuildingId' => 'required|exists:edificios,id',
            'chestLabel' => 'required|string|max:50',
            'chestLocation' => 'nullable|string|max:1000',
        ]);

        $building = Edificio::query()
            ->where('propiedad_id', $this->selectedPropertyId)
            ->where('activo', true)
            ->findOrFail($this->selectedBuildingId);
        $chest = $this->editingChestId !== ''
            ? Cofre::query()
                ->where('edificio_id', $building->id)
                ->findOrFail($this->editingChestId)
            : null;

        $chestLabelRules = [
            'required',
            'string',
            'max:50',
            Rule::unique('cofres', 'label')->where('edificio_id', $building->id),
        ];
        if ($chest) {
            $chestLabelRules[3]->ignore($chest->id);
        }

        $this->validate([
            'chestLabel' => $chestLabelRules,
        ]);

        if (! Propiedades::query()->whereKey($this->selectedPropertyId)->where('is_active', true)->exists()) {
            $this->addError('selectedPropertyId', 'Activa la propiedad antes de agregar cofres.');

            return;
        }

        if (! $chest && $building->chests()->where('is_active', true)->count() >= $building->capacidad_max_cofres) {
            $this->addError('chestLabel', 'El edificio alcanzó su capacidad máxima de cofres.');

            return;
        }

        $wasEditing = $chest !== null;
        $chest ??= new Cofre;
        $chest->fill([
            'edificio_id' => $building->id,
            'label' => trim($this->chestLabel),
            'location_description' => trim($this->chestLocation) ?: null,
        ]);

        if (! $chest->exists) {
            $chest->is_active = true;
        }

        $chest->save();
        $this->resetChestForm();
        $this->dispatch('notify', [
            'message' => $wasEditing ? 'Cofre actualizado.' : 'Cofre agregado.',
            'type' => 'success',
        ]);
    }

    public function editChest(int $chestId): void
    {
        $this->authorizeManager();

        $chest = Cofre::query()
            ->where('edificio_id', $this->selectedBuildingId)
            ->findOrFail($chestId);
        $this->editingChestId = (string) $chest->id;
        $this->chestLabel = $chest->label;
        $this->chestLocation = $chest->location_description ?? '';
        $this->resetValidation();
    }

    public function cancelChestEdit(): void
    {
        $this->resetChestForm();
        $this->resetValidation();
    }

    public function toggleChest(int $chestId): void
    {
        $this->authorizeManager();

        $chest = Cofre::query()
            ->whereHas('building', fn ($query) => $query->where('propiedad_id', $this->selectedPropertyId))
            ->findOrFail($chestId);

        $chest->update(['is_active' => ! $chest->is_active]);

        $this->dispatch('notify', [
            'message' => $chest->is_active ? 'Cofre activado.' : 'Cofre desactivado.',
            'type' => 'success',
        ]);
    }

    public function assignCharacter(int $chestId): void
    {
        $this->authorizeManager();

        $characterId = (int) ($this->assignmentCharacterIds[$chestId] ?? 0);
        $this->validate([
            "assignmentCharacterIds.$chestId" => 'required|integer|exists:personajes,id',
        ]);

        try {
            app(CofreManagementService::class)->assign($chestId, $characterId, Auth::user());
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->assignmentCharacterIds[$chestId]);
        $this->dispatch('notify', ['message' => 'Personaje asignado al cofre.', 'type' => 'success']);
    }

    public function releaseAssignment(int $assignmentId): void
    {
        $this->authorizeManager();
        $reason = trim($this->releaseReasons[$assignmentId] ?? '');
        if ($reason === '') {
            $this->addError("releaseReasons.$assignmentId", 'Indica el motivo de la liberación.');

            return;
        }

        try {
            app(CofreManagementService::class)->release($assignmentId, Auth::user(), $reason);
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->releaseReasons[$assignmentId]);
        $this->dispatch('notify', ['message' => 'Asignación liberada; se conservó su historial.', 'type' => 'success']);
    }

    public function resolveDepartureReview(int $reviewId, string $decision): void
    {
        $this->authorizeManager();

        try {
            app(CofreManagementService::class)->resolveDepartureReview(
                $reviewId,
                $decision,
                Auth::user(),
                $this->releaseReasons["review-$reviewId"] ?? null
            );
        } catch (DomainException $exception) {
            $this->dispatch('notify', ['message' => $exception->getMessage(), 'type' => 'error']);

            return;
        }

        unset($this->releaseReasons["review-$reviewId"]);
        $message = $decision === 'release'
            ? 'Se liberó el cofre del personaje.'
            : 'Se conservó la asignación del personaje.';
        $this->dispatch('notify', ['message' => $message, 'type' => 'success']);
    }

    public function cancelPropertyEdit(): void
    {
        $this->resetPropertyForm();
        $this->resetValidation();
    }

    private function resetPropertyForm(): void
    {
        $this->reset(
            'propertyName',
            'propertyDescription',
            'propertyOwnerId',
            'editingPropertyId',
            'propertyMap'
        );
        $this->propertyType = 'HO';
    }

    private function resetBuildingForm(): void
    {
        $this->reset(
            'buildingNumber',
            'buildingName',
            'buildingDescription',
            'editingBuildingId',
            'buildingMap'
        );
        $this->buildingType = 'CASA';
        $this->buildingCapacity = '13';
    }

    private function resetChestForm(): void
    {
        $this->reset('chestLabel', 'chestLocation', 'editingChestId');
        $this->resetValidation();
    }

    private function authorizeManager(): void
    {
        abort_unless(app(CofreAccess::class)->allows(Auth::user()), 403);
    }
}
