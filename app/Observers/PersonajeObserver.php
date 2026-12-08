<?php

namespace App\Observers;

use App\Models\Personaje;
use App\Services\Cofres\CofreManagementService;

class PersonajeObserver
{
    public function updated(Personaje $personaje): void
    {
        if (! $personaje->wasChanged('miembro')) {
            return;
        }

        $service = app(CofreManagementService::class);

        if ($personaje->miembro) {
            $service->cancelDepartureReviews($personaje);

            return;
        }

        $service->createDepartureReviews($personaje);
    }
}
