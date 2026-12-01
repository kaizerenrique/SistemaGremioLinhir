<?php

namespace App\Services\Discord;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    /**
     * Token del bot de Discord.
     */
    protected ?string $botToken;

    /**
     * Base de la API de Discord.
     */
    protected string $apiBase = 'https://discord.com/api/v10';

    /**
     * Timeout para las peticiones HTTP (segundos).
     */
    protected int $timeout = 10;

    public function __construct()
    {
        $this->botToken = config('services.discord.bot_token');
    }

    /**
     * Envía un mensaje directo a un usuario de Discord.
     *
     * @return bool true si el DM se entregó, false en caso contrario.
     */
    public function sendDirectMessage(
        string $discordUserId,
        string $message,
        bool $disableMentions = false,
        ?string $attachmentPath = null
    ): bool
    {
        if (empty($this->botToken)) {
            Log::warning('NotificationService: bot_token no configurado, DM no enviado.', [
                'discord_user_id' => $discordUserId,
            ]);
            return false;
        }

        try {
            $attachmentContent = null;
            $attachmentMimeType = null;
            $attachmentName = null;

            if ($attachmentPath !== null) {
                if (! is_file($attachmentPath)) {
                    Log::warning('NotificationService: archivo adjunto no encontrado, DM no enviado.', [
                        'discord_user_id' => $discordUserId,
                    ]);
                    return false;
                }

                $attachmentContent = file_get_contents($attachmentPath);
                $attachmentMimeType = mime_content_type($attachmentPath);
                $attachmentName = basename($attachmentPath);

                if ($attachmentContent === false || ! is_string($attachmentMimeType) || ! str_starts_with($attachmentMimeType, 'image/')) {
                    Log::warning('NotificationService: archivo adjunto no válido, DM no enviado.', [
                        'discord_user_id' => $discordUserId,
                    ]);
                    return false;
                }
            }

            // ---------------------------------------------------------
            // 1. Crear (u obtener) el canal DM con el usuario
            // ---------------------------------------------------------
            $channelResponse = Http::withToken($this->botToken, 'Bot')
                ->timeout($this->timeout)
                ->post("{$this->apiBase}/users/@me/channels", [
                    'recipient_id' => $discordUserId,
                ]);

            if (!$channelResponse->successful()) {
                Log::warning('NotificationService: no se pudo crear el canal DM.', [
                    'discord_user_id' => $discordUserId,
                    'status'          => $channelResponse->status(),
                    'body'            => $channelResponse->body(),
                ]);
                return false;
            }

            $channelId = $channelResponse->json('id');

            if (empty($channelId)) {
                Log::warning('NotificationService: respuesta sin channel id.', [
                    'discord_user_id' => $discordUserId,
                ]);
                return false;
            }

            // ---------------------------------------------------------
            // 2. Enviar el mensaje al canal DM
            // ---------------------------------------------------------
            $payload = ['content' => $message];
            if ($disableMentions) {
                $payload['allowed_mentions'] = ['parse' => []];
            }

            $request = Http::withToken($this->botToken, 'Bot')
                ->timeout($this->timeout);

            if ($attachmentContent !== null && $attachmentName !== null && $attachmentMimeType !== null) {
                $payload['attachments'] = [
                    ['id' => 0, 'filename' => $attachmentName],
                ];

                $messageResponse = $request
                    ->attach('files[0]', $attachmentContent, $attachmentName, [
                        'Content-Type' => $attachmentMimeType,
                    ])
                    ->post("{$this->apiBase}/channels/{$channelId}/messages", [
                        'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
                    ]);
            } else {
                $messageResponse = $request->post("{$this->apiBase}/channels/{$channelId}/messages", $payload);
            }

            if (!$messageResponse->successful()) {
                Log::warning('NotificationService: no se pudo enviar el DM.', [
                    'discord_user_id' => $discordUserId,
                    'channel_id'      => $channelId,
                    'status'          => $messageResponse->status(),
                    'body'            => $messageResponse->body(),
                ]);
                return false;
            }

            return true;

        } catch (\Throwable $e) {
            Log::error('NotificationService: excepción al enviar DM.', [
                'discord_user_id' => $discordUserId,
                'error'           => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Envía un payload a un webhook de Discord.
     *
     * @return bool true si el webhook respondió OK, false en caso contrario.
     */
    public function sendWebhook(string $webhookUrl, array $payload): bool
    {
        try {
            $response = Http::timeout($this->timeout)->post($webhookUrl, $payload);

            if (!$response->successful()) {
                Log::warning('NotificationService: fallo al enviar webhook.', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return false;
            }

            return true;

        } catch (\Throwable $e) {
            Log::error('NotificationService: excepción al enviar webhook.', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}