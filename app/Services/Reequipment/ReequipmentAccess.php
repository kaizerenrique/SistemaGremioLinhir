<?php

namespace App\Services\Reequipment;

use App\Models\User;

class ReequipmentAccess
{
    public function allows(?User $user): bool
    {
        return $user !== null
            && ($user->can('manage_reequipments')
                || $user->hasAnyRole(['Administrador', 'Oficial', 'Sub-Oficial']));
    }
}
