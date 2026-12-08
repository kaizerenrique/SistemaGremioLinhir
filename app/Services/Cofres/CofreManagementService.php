<?php

namespace App\Services\Cofres;

use App\Models\AsignacionCofre;
use App\Models\Cofre;
use App\Models\EventoAsignacionCofre;
use App\Models\Personaje;
use App\Models\RevisionSalidaCofre;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CofreManagementService
{
    public function assign(int $chestId, int $characterId, User $actor): AsignacionCofre
    {
        return DB::transaction(function () use ($chestId, $characterId, $actor) {
            $chest = Cofre::query()
                ->with('building.property')
                ->lockForUpdate()
                ->findOrFail($chestId);

            if (! $chest->is_active || ! $chest->building?->activo || ! $chest->building?->property?->is_active) {
                throw new DomainException('El cofre, edificio o propiedad no está activo.');
            }

            $character = Personaje::query()->lockForUpdate()->findOrFail($characterId);
            $guildId = config('app.linhir_gremio_id');
            if (! $guildId || ! $character->miembro || $character->GuildId !== $guildId) {
                throw new DomainException('Solo se pueden asignar cofres a personajes activos de Linhir.');
            }

            $assignments = AsignacionCofre::query()
                ->where('cofre_id', $chest->id)
                ->whereNull('released_at')
                ->lockForUpdate();

            if ((clone $assignments)->where('personaje_id', $character->id)->exists()) {
                throw new DomainException('Este personaje ya está asignado a este cofre.');
            }

            if ((clone $assignments)->count() >= 2) {
                throw new DomainException('El cofre ya tiene el máximo de dos personajes asignados.');
            }

            $assignment = AsignacionCofre::create([
                'cofre_id' => $chest->id,
                'personaje_id' => $character->id,
                'assigned_by_user_id' => $actor->id,
                'assigned_at' => now(),
            ]);

            $this->recordEvent($assignment, 'assigned', $actor, null);

            return $assignment->load(['chest.building.property', 'character']);
        });
    }

    public function release(int $assignmentId, User $actor, string $reason): AsignacionCofre
    {
        return DB::transaction(function () use ($assignmentId, $actor, $reason) {
            $assignment = AsignacionCofre::query()->lockForUpdate()->findOrFail($assignmentId);

            if ($assignment->released_at) {
                throw new DomainException('La asignación ya fue liberada.');
            }

            $assignment->update([
                'released_at' => now(),
                'release_reason' => $reason,
            ]);

            $assignment->reviews()
                ->where('status', 'pending')
                ->update([
                    'status' => 'resolved',
                    'decision' => 'release',
                    'decided_by_user_id' => $actor->id,
                    'notes' => $reason,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->recordEvent($assignment, 'released', $actor, $reason);

            return $assignment->refresh();
        });
    }

    public function createDepartureReviews(Personaje $character): void
    {
        DB::transaction(function () use ($character) {
            $assignments = AsignacionCofre::query()
                ->where('personaje_id', $character->id)
                ->whereNull('released_at')
                ->lockForUpdate()
                ->get();

            foreach ($assignments as $assignment) {
                if ($assignment->reviews()->where('status', 'pending')->exists()) {
                    continue;
                }

                $assignment->reviews()->create([
                    'status' => 'pending',
                ]);

                $this->recordEvent(
                    $assignment,
                    'departure_review_requested',
                    null,
                    'El personaje dejó de pertenecer a Linhir; requiere decisión de un oficial.'
                );
            }
        });
    }

    public function cancelDepartureReviews(Personaje $character): void
    {
        DB::transaction(function () use ($character) {
            $reviews = RevisionSalidaCofre::query()
                ->where('status', 'pending')
                ->whereHas('assignment', fn ($query) => $query
                    ->where('personaje_id', $character->id)
                    ->whereNull('released_at'))
                ->with('assignment')
                ->lockForUpdate()
                ->get();

            foreach ($reviews as $review) {
                $review->update([
                    'status' => 'cancelled',
                    'decision' => 'rejoined',
                    'notes' => 'El personaje volvió a Linhir antes de la revisión.',
                    'decided_at' => now(),
                ]);

                $this->recordEvent(
                    $review->assignment,
                    'departure_review_cancelled',
                    null,
                    'El personaje volvió a Linhir antes de la revisión.'
                );
            }
        });
    }

    public function resolveDepartureReview(
        int $reviewId,
        string $decision,
        User $actor,
        ?string $notes = null
    ): RevisionSalidaCofre {
        if (! in_array($decision, ['keep', 'release'], true)) {
            throw new DomainException('La decisión de revisión no es válida.');
        }

        return DB::transaction(function () use ($reviewId, $decision, $actor, $notes) {
            $review = RevisionSalidaCofre::query()
                ->with('assignment')
                ->lockForUpdate()
                ->findOrFail($reviewId);
            $assignment = AsignacionCofre::query()
                ->lockForUpdate()
                ->findOrFail($review->asignacion_cofre_id);

            if ($review->status !== 'pending') {
                throw new DomainException('Esta revisión ya fue atendida.');
            }

            if ($decision === 'release' && ! $assignment->released_at) {
                $assignment->update([
                    'released_at' => now(),
                    'release_reason' => $notes ?: 'Liberada tras revisión por salida del gremio.',
                ]);
            }

            $review->update([
                'status' => 'resolved',
                'decision' => $decision,
                'decided_by_user_id' => $actor->id,
                'notes' => $notes,
                'decided_at' => now(),
            ]);

            $this->recordEvent(
                $assignment,
                $decision === 'release' ? 'offboarding_released' : 'offboarding_kept',
                $actor,
                $notes
            );

            return $review->refresh();
        });
    }

    public function pendingDepartureReviews(): Collection
    {
        return RevisionSalidaCofre::query()
            ->where('status', 'pending')
            ->with([
                'assignment.character',
                'assignment.chest.building.property',
            ])
            ->oldest()
            ->get();
    }

    private function recordEvent(
        AsignacionCofre $assignment,
        string $action,
        ?User $actor,
        ?string $notes
    ): void {
        EventoAsignacionCofre::create([
            'asignacion_cofre_id' => $assignment->id,
            'action' => $action,
            'actor_user_id' => $actor?->id,
            'notes' => $notes,
            'created_at' => now(),
        ]);
    }
}
