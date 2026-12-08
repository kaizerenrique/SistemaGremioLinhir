<?php

namespace App\Listeners;

use App\Models\Role;
use Illuminate\Auth\Events\Registered;

class RegisteredEvent
{
    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(Registered $event): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'Usuario', 'guard_name' => 'web'],
            ['is_system' => true],
        );

        $event->user->assignRole($role);
    }
}
