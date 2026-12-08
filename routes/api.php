<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ApisController;
use App\Http\Controllers\Api\OllamaController;
use App\Http\Controllers\Api\Bot\TaskController;
use App\Http\Controllers\Api\Bot\ReportController;
use App\Http\Controllers\Api\Bot\PointController;
use App\Http\Controllers\Api\Bot\IdentityController;
use App\Http\Controllers\Api\Bot\CtaController;
use App\Http\Controllers\Api\Bot\CompositionController;
use App\Http\Controllers\Api\Bot\ActivityController;
use App\Http\Controllers\Api\Bot\GuildBankController;
use App\Http\Controllers\Api\Bot\WithdrawalController;
use App\Http\Controllers\Api\Bot\ReequipmentController;
use App\Http\Controllers\Api\Bot\CofreController;
use App\Http\Controllers\CofreImageController;

// Redirección a proveedor (discord)
Route::get('/auth/discord', [UserController::class, 'redirect_api']);
Route::get('/auth/discord/callback', [UserController::class, 'callback_api']);



Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [UserController::class, 'getUser']);
    Route::post('/logout', [UserController::class, 'logout']);
});


/*
|--------------------------------------------------------------------------
| BOT LINHIR — API dedicada para bots oficiales
|--------------------------------------------------------------------------
| Autenticación: Sanctum Bearer token (cuenta bot existente).
| Consumida por: Linhir Assistant Bot y futuros bots del sistema.
|
| - /api/bot/* se reserva para comandos de bots.
| - Las consultas requieren la ability "read".
| - Las operaciones que modifican datos requieren la ability "write".
|--------------------------------------------------------------------------
*/

Route::prefix('bot')->middleware('auth:sanctum')->group(function () {
    Route::middleware('ability:read')->group(function () {
        Route::get('/horario', [ApisController::class, 'horario']);
        Route::get('/oro', [ApisController::class, 'valordeloro']);
        Route::get('/members', [IdentityController::class, 'listMembers']);
        Route::post('/search-character', [IdentityController::class, 'searchCharacter']);
        Route::get('/members/{discord_user_id}/balance', [IdentityController::class, 'balance']);
        Route::get('/allied-guilds', [IdentityController::class, 'alliedGuilds']);

        Route::get('/tasks', [TaskController::class, 'index']);
        Route::get('/reports/pending', [ReportController::class, 'pending']);
        Route::get('/ranking', [PointController::class, 'ranking']);
        Route::get('/points/history/{discord_user_id}', [PointController::class, 'history']);
        Route::get('/points/{discord_user_id}', [PointController::class, 'show']);

        Route::get('/ctas/active', [CtaController::class, 'active']);
        Route::get('/ctas/pending-reminders', [CtaController::class, 'pendingReminders']);
        Route::get('/ctas/pending-announcements', [CtaController::class, 'pendingAnnouncements']);
        Route::get('/ctas', [CtaController::class, 'index']);
        Route::get('/ctas/pending-payment', [CtaController::class, 'pendingPayment']);
        Route::get('/ctas/voice-channels', [CtaController::class, 'voiceChannels']);
        Route::get('/ctas/{id}', [CtaController::class, 'show']);

        Route::get('/compositions', [CompositionController::class, 'index']);

        Route::get('/activities/{id}', [ActivityController::class, 'show']);
        Route::get('/activities', [ActivityController::class, 'index']);

        Route::get('/guild-balance', [GuildBankController::class, 'balance']);
        Route::get('/withdrawals/pending', [WithdrawalController::class, 'pending']);
        Route::get('/withdrawals/mine', [WithdrawalController::class, 'mine']);
        Route::get('/guild-transactions', [GuildBankController::class, 'index']);

        Route::get('/reequipments/announcements/pending', [ReequipmentController::class, 'pendingAnnouncements']);
        Route::get('/reequipments/requests/pending', [ReequipmentController::class, 'pendingRequests']);

        Route::get('/chests/members/{discordUserId}', [CofreController::class, 'member']);
        Route::get('/chests/characters', [CofreController::class, 'searchCharacters']);
        Route::get('/chests/characters/{albionId}', [CofreController::class, 'character']);
        Route::get('/chests/properties/{property}/map', [CofreImageController::class, 'apiPropertyMap'])
            ->name('api.bot.chests.properties.map');
        Route::get('/chests/buildings/{building}/map', [CofreImageController::class, 'apiBuildingMap'])
            ->name('api.bot.chests.buildings.map');
    });

    Route::middleware('ability:write')->group(function () {
        Route::post('/register-character', [IdentityController::class, 'registerCharacter']);
        Route::post('/sync-registration', [IdentityController::class, 'syncRegistration']);

        Route::post('/tasks', [TaskController::class, 'store']);
        Route::put('/tasks/{id}', [TaskController::class, 'update']);
        Route::delete('/tasks/{id}', [TaskController::class, 'destroy']);

        Route::post('/reports', [ReportController::class, 'store']);
        Route::put('/reports/{id}/approve', [ReportController::class, 'approve']);
        Route::put('/reports/{id}/reject', [ReportController::class, 'reject']);

        Route::post('/points/add', [PointController::class, 'add']);
        Route::post('/points/spend', [PointController::class, 'spend']);

        Route::post('/ctas/{id}/clear-voice-channel', [CtaController::class, 'clearVoiceChannel']);
        Route::post('/ctas', [CtaController::class, 'store']);
        Route::post('/ctas/{id}/join', [CtaController::class, 'join']);
        Route::post('/ctas/{id}/absent', [CtaController::class, 'absent']);
        Route::post('/ctas/{id}/cancel', [CtaController::class, 'cancel']);
        Route::post('/ctas/{id}/reminder-sent', [CtaController::class, 'markReminderSent']);
        Route::post('/ctas/{id}/mark-announced', [CtaController::class, 'markAnnounced']);
        Route::post('/ctas/{id}/voice-channel', [CtaController::class, 'updateVoiceChannel']);
        Route::post('/ctas/{id}/voice-time', [CtaController::class, 'addVoiceTime']);
        Route::post('/ctas/{id}/announce', [CtaController::class, 'updateAnnounceTime']);

        Route::post('/compositions', [CompositionController::class, 'store']);
        Route::delete('/compositions/{id}', [CompositionController::class, 'destroy']);

        Route::post('/activities', [ActivityController::class, 'store']);

        Route::post('/guild-transactions', [GuildBankController::class, 'store']);

        Route::post('/withdrawals', [WithdrawalController::class, 'store']);
        Route::post('/withdrawals/{id}/approve', [WithdrawalController::class, 'approve']);
        Route::post('/withdrawals/{id}/reject', [WithdrawalController::class, 'reject']);

        Route::post('/reequipments/requests', [ReequipmentController::class, 'storeRequest']);
        Route::post('/reequipments/events/{eventId}/announced', [ReequipmentController::class, 'markAnnounced']);
        Route::post('/reequipments/requests/{requestId}/approve', [ReequipmentController::class, 'approve']);
        Route::post('/reequipments/requests/{requestId}/reject', [ReequipmentController::class, 'reject']);
        Route::post('/reequipments/requests/{requestId}/deliver', [ReequipmentController::class, 'deliver']);
    });
});

