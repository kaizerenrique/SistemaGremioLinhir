<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Console\Commands\CheckServerStatus;
use App\Console\Commands\IntegrantesDeLinhir;
use App\Console\Commands\UpdateFamaSemanal;
use App\Console\Commands\UpdateGoldPrice;
use App\Console\Commands\GenerateSitemap;
use App\Console\Commands\DiscordBirthdayNotification;
use App\Console\Commands\UpdateEspecialidadesSemanales;
use App\Console\Commands\CheckNewBlogPosts;
use App\Console\Commands\SyncDiscordRoles;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');




Schedule::command(CheckServerStatus::class)
        ->everyFifteenSeconds()  // Ejecutar cada 15 segundos
        ->between('09:58', '11:10') // Solo en este rango horario UTC '09:58', '11:10'
        ->withoutOverlapping()   // Prevenir ejecuciones simultáneas
        ->onOneServer();         // Para entornos con múltiples servidores

Schedule::command(IntegrantesDeLinhir::class)->hourly();

// Ejecutar cada día a las 03:00 para mantener actualizados los valores
Schedule::command(UpdateFamaSemanal::class)->hourly();

// Ejecución especial los lunes a las 00:05 para capturar inicio de semana
Schedule::command(UpdateFamaSemanal::class)->weeklyOn(1, '00:10');

// Ejecución especial los domingos a las 23:55 para capturar fin de seman
Schedule::command(UpdateFamaSemanal::class)->weeklyOn(0, '23:50');   

// Ejecucion para revisar el valor del oro
Schedule::command(UpdateGoldPrice::class)->hourly();

// Ejecucion para generar mapa del sitio 
Schedule::command(GenerateSitemap::class)->weekly();

// Ejecucion para cumpleaños 
Schedule::command(DiscordBirthdayNotification::class)->dailyAt('10:00')->description('Enviar notificaciones de cumpleaños a Discord')->onOneServer(); 

// Ejecuta para rapas de especialidad
Schedule::command(UpdateEspecialidadesSemanales::class)->hourly();

Schedule::command(CheckNewBlogPosts::class)
    ->everyThirtyMinutes() // Puede ser cada 15, 30 o 60 minutos según tu frecuencia de publicación
    ->withoutOverlapping()
    ->onOneServer();

// NUEVA TAREA: Sincronización de batallas recientes de Linhir
Schedule::command('app:sync-battles --range=day --limit=50')
    ->everyThirtyMinutes() // Cada 30 minutos (puedes cambiarlo a hourly)
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sincronizar batallas recientes de Linhir');

// Sincroniza las batallas de todos los gremios de la alianza HRL (desfasado 5 min
// del comando de Linhir para evitar que ambos encolen la misma batalla).
Schedule::command('app:sync-alliance-battles --range=day --limit=50')
    ->cron('5,35 * * * *')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sincronizar batallas de todos los gremios de HRL');

// Muertes recientes (incluye enfrentamientos que Albion no registra como batalla).
Schedule::command('app:sync-kill-events --members=130 --hours=12')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sincronizar muertes recientes de Linhir para reequipos');

// Traduce los nombres de los ítems para los anuncios de reequipo.
Schedule::command('app:sync-item-names --api-limit=50')
    ->dailyAt('04:20')
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sincronizar nombres en español de los ítems');

Schedule::command(SyncDiscordRoles::class)
    ->hourly() // o cada 30 minutos si lo deseas
    ->withoutOverlapping()
    ->onOneServer()
    ->description('Sincroniza roles de Discord con la web');

Schedule::command(\App\Console\Commands\SendCtaReminders::class)
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command(\App\Console\Commands\SyncAlliedGuilds::class)
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer();