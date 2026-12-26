<?php

use App\Http\Controllers\SecretSantaResultController;
use App\Http\Controllers\SocialiteAuthController;
use App\Http\Controllers\CofreImageController;
use App\Livewire\Blog\BlogIndex;
use App\Livewire\Blog\BlogShow;
use App\Models\GuildEvent;
use App\Models\GuildEventParticipant;
use App\Services\Reequipment\ReequipmentAccess;
use App\Services\Cofres\CofreAccess;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// =========================================================
// RUTAS PÚBLICAS
// =========================================================
Route::get('/', fn () => view('welcome'))->name('welcome');

Route::get('/calculadora-de-cultivos', fn () => view('calculadoradesemillas'))
    ->name('calculadoradesemillas');

Route::get('/calculadora-de-cocina', fn () => view('calculadoradecocina'))
    ->name('calculadoradecocina');

Route::get('/calculadora-de-crianza', fn () => view('calculadoradecrianza'))
    ->name('calculadoradecrianza');

Route::get('/auth/redirect', [SocialiteAuthController::class, 'redirect'])->name('auth.redirect');
Route::get('/auth/callback', [SocialiteAuthController::class, 'callback'])->name('auth.callback');

Route::get('/sitemap.xml', fn () => response()->file(public_path('sitemap.xml')));

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/regalo/amigo-secreto/{token}', [SecretSantaResultController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('events.secret-santa.result');

    Route::get('/regalo/amigo-secreto/{token}/cofre', [SecretSantaResultController::class, 'image'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('events.secret-santa.image');
});

// Blog (público)
Route::get('/blog', BlogIndex::class)->name('blog.index');
Route::get('/blog/{id}', BlogShow::class)->name('blog.show');

// =========================================================
// RUTAS AUTENTICADAS
// =========================================================
Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {

    // -----------------------------------------------
    // Acceso general (cualquier usuario autenticado)
    // -----------------------------------------------
    Route::get('/dashboard', fn () => view('dashboard'))->name('dashboard');

    Route::get('/cuentapersonal', fn () => view('paginas.cuentapersonal'))
        ->name('cuentapersonal');

    Route::get('/registro_de_personaje', fn () => view('paginas.personajesregistro'))
        ->name('personajesregistro');

    // -----------------------------------------------
    // Módulos del gremio (Ver Linhir)
    // -----------------------------------------------
    Route::middleware('can:Ver Linhir')->group(function () {
        Route::get('/linhir', fn () => view('paginas.linhir-listado'))->name('linhir');
        Route::get('/ranking', fn () => view('paginas.ranking'))->name('ranking');
    });

    // -----------------------------------------------
    // Batallas
    // -----------------------------------------------
    Route::middleware('can:Ver Batallas')->group(function () {

        // Análisis de Guerra
        Route::get('/battles/war-analysis', fn () => view('paginas.war-analysis'))
            ->name('battles.war-analysis');

        // Análisis de Guerra por Alianza
        Route::get('/battles/alliance-war-analysis', fn () => view('paginas.alliance-war-analysis'))
            ->name('battles.alliance-war-analysis');

        Route::get('/battles/multi', function () {
            return view('paginas.battle-multi', [
                'ids' => (string) request()->query('ids', ''),
            ]);
        })->name('battles.multi');

        Route::get('/battles', fn () => view('paginas.battles'))->name('battles.index');

        Route::get('/battles/{id}', fn ($id) => view('paginas.battle-detail', ['id' => $id]))
            ->name('battles.show');
    });

    // -----------------------------------------------
    // Discord
    // -----------------------------------------------
    Route::middleware('can:Ver Discord')->group(function () {
        Route::get('/admin/discord', fn () => view('paginas.discord'))->name('discord.index');
    });

    // -----------------------------------------------
    // Usuarios
    // -----------------------------------------------
    Route::middleware('can:Ver Usuarios')->group(function () {
        Route::get('/usuarios', fn () => view('paginas.usuarios'))->name('usuarios');
    });

    // -----------------------------------------------
    // Tareas
    // -----------------------------------------------
    Route::middleware('can:manage_tasks')->group(function () {
        Route::get('/admin/tasks', fn () => view('paginas.tasks-management'))->name('tasks.management');
    });

    Route::get('/admin/reequipos', function () {
        abort_unless(app(ReequipmentAccess::class)->allows(auth()->user()), 403);

        return view('paginas.reequipment-management');
    })->name('reequipments.index');

    Route::get('/admin/cofres', function () {
        abort_unless(app(CofreAccess::class)->allows(auth()->user()), 403);

        return view('paginas.cofres-management');
    })->name('cofres.index');

    Route::get('/admin/cofres/propiedades/{property}/imagen', [CofreImageController::class, 'propertyMap'])
        ->name('cofres.property-image');
    Route::get('/admin/cofres/edificios/{building}/imagen', [CofreImageController::class, 'buildingMap'])
        ->name('cofres.building-image');

    Route::get('/admin/eventos', function () {
        abort_unless(auth()->user()->hasRole('Administrador'), 403);

        return view('paginas.eventos-index');
    })->name('events.index');

    Route::get('/admin/eventos/{event}/imagen-cofre', function (GuildEvent $event) {
        abort_unless(auth()->user()->hasRole('Administrador'), 403);
        abort_unless(is_string($event->location_image_path) && $event->location_image_path !== '', 404);
        abort_unless(Storage::disk('local')->exists($event->location_image_path), 404);

        return response()->file(Storage::disk('local')->path($event->location_image_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('events.chest-image');

    Route::get('/admin/eventos/{event}/participantes/{participant}/imagen-cofre', function (
        GuildEvent $event,
        GuildEventParticipant $participant
    ) {
        abort_unless(auth()->user()->hasRole('Administrador'), 403);
        abort_unless($participant->guild_event_id === $event->id, 404);

        $imagePath = $participant->location_image_path ?? $event->location_image_path;
        abort_unless(is_string($imagePath) && $imagePath !== '', 404);
        abort_unless(Storage::disk('local')->exists($imagePath), 404);

        return response()->file(Storage::disk('local')->path($imagePath), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->name('events.participant-chest-image');

    // -----------------------------------------------
    // Roles y Permisos
    // -----------------------------------------------
    Route::middleware('can:Ver Roles y Permisos')->group(function () {
        Route::get('/roles', fn () => view('paginas.rolesypermisos'))->name('roles');
    });

    // -----------------------------------------------
    // Aliados HRL
    // -----------------------------------------------
    Route::middleware('can:manage_alliances')->group(function () {
        Route::get('/admin/aliados', fn () => view('paginas.aliados-index'))
            ->name('aliados.index');
    });

    // Lista Negra
    Route::middleware('can:manage_alliances')->group(function () {
        Route::get('/admin/blacklist', fn () => view('paginas.blacklist-index'))
            ->name('blacklist.index');
    });

    // -----------------------------------------------
    // CTAs
    // -----------------------------------------------
    // ⚠️ IMPORTANTE: ctas.create DEBE ir antes de ctas.show
    // para que /ctas/crear no se confunda con /ctas/{id}
    Route::middleware('can:Gestionar CTAs')->group(function () {
        Route::get('/ctas/crear', fn () => view('paginas.crear-cta'))
            ->name('ctas.create');

        Route::get('/admin/composiciones', fn () => view('paginas.composiciones'))
            ->name('composiciones.index');
    });

    Route::middleware('can:Ver CTAs')->group(function () {
        Route::get('/ctas', fn () => view('paginas.ctas-index'))->name('ctas.index');
        Route::get('/ctas/{id}', fn ($id) => view('paginas.cta-detail', ['id' => $id]))
            ->name('ctas.show');
    });

    // -----------------------------------------------
    // Actividades
    // -----------------------------------------------
    Route::middleware('can:Ver Actividades')->group(function () {
        Route::get('/actividades', fn () => view('paginas.actividades-index'))
            ->name('actividades.index');
    });

    // -----------------------------------------------
    // Cuenta gremial
    // -----------------------------------------------
    Route::middleware('can:Ver Cuenta Gremial')->group(function () {
        Route::get('/cuenta-gremial', fn () => view('paginas.cuenta-gremial'))
            ->name('cuenta-gremial.index');
    });

    // -----------------------------------------------
    // Solicitudes de retiro
    // -----------------------------------------------
    Route::middleware('can:Gestionar Cuenta Gremial')->group(function () {
        Route::get('/admin/retiros', fn () => view('paginas.retiros-pendientes'))
            ->name('retiros.admin');
    });

    // -----------------------------------------------
    // Dashboard Administrativo (NUEVO)
    // -----------------------------------------------
    Route::middleware('can:Ver Usuarios')->group(function () {
        Route::get('/admin/dashboard', fn () => view('paginas.admin-dashboard'))
            ->name('admin.dashboard');
    });

    Route::get('/admin/configuraciones', function () {
        abort_unless(auth()->user()->hasRole('Administrador'), 403);

        return view('paginas.admin-configuraciones');
    })->name('admin.configuraciones');

    // Calendario de cumpleaños
    Route::middleware('can:Ver Linhir')->group(function () {
        Route::get('/cumpleanos', fn () => view('paginas.cumpleanos'))
            ->name('cumpleanos.index');
    });

});
