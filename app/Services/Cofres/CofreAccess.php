<?php

namespace App\Services\Cofres;

use App\Models\User;

class CofreAccess
{
    public function allows(?User $user): bool
    {
        return $user !== null
            && ($user->can('manage_chests')
                || $user->hasAnyRole(['Administrador', 'Oficial', 'Sub-Oficial']));
    }
}
