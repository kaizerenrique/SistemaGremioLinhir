<?php

namespace Tests\Feature;

use App\Jobs\SendSecretSantaMessages;
use App\Models\GuildEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecretSantaDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_only_each_recipient_assignment_and_notifies_the_administrator_with_a_summary(): void
    {
        config(['services.discord.bot_token' => 'test-token']);
        Storage::fake('local');
        $anaImagePath = UploadedFile::fake()->image('ana-chest.png')->store('secret-santa', 'local');
        $brunoImagePath = UploadedFile::fake()->image('bruno-chest.png')->store('secret-santa', 'local');
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/users/@me/channels')) {
                return Http::response(['id' => 'dm-'.$request['recipient_id']], 200);
            }

            return Http::response(['id' => 'message-1'], 200);
        });

        $event = GuildEvent::create([
            'type' => 'secret_santa',
            'name' => 'Prueba navideña',
            'description' => 'Deja el regalo en el cofre antes del evento.',
            'admin_discord_user_id' => 'admin-1',
            'status' => 'sending',
            'admin_notification_status' => 'pending',
        ]);
        $event->participants()->createMany([
            [
                'participant_name' => 'Ana',
                'recipient_name' => 'Bruno',
                'participant_discord_user_id' => 'ana-1',
                'recipient_discord_user_id' => 'bruno-1',
                'location_image_path' => $anaImagePath,
                'delivery_status' => 'pending',
            ],
            [
                'participant_name' => 'Bruno',
                'recipient_name' => 'Ana',
                'participant_discord_user_id' => 'bruno-1',
                'recipient_discord_user_id' => 'ana-1',
                'location_image_path' => $brunoImagePath,
                'delivery_status' => 'pending',
            ],
        ]);

        SendSecretSantaMessages::dispatchSync($event->id);

        $event->refresh();
        self::assertSame('completed', $event->status);
        self::assertSame('sent', $event->admin_notification_status);
        self::assertSame(2, $event->participants()->where('delivery_status', 'sent')->count());
        $anaImageName = basename($anaImagePath);
        $brunoImageName = basename($brunoImagePath);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/dm-ana-1/messages'
            && $this->hasImageAttachment($request, $anaImageName)
            && $this->payload($request)['content'] === "🎄 ¡Amigo secreto!\n\nDeja el regalo en el cofre antes del evento.\n\nTu amigo secreto es **Bruno**."
            && $this->payload($request)['allowed_mentions'] === ['parse' => []]);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/dm-bruno-1/messages'
            && $this->hasImageAttachment($request, $brunoImageName)
            && $this->payload($request)['content'] === "🎄 ¡Amigo secreto!\n\nDeja el regalo en el cofre antes del evento.\n\nTu amigo secreto es **Ana**."
            && $this->payload($request)['allowed_mentions'] === ['parse' => []]);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/dm-admin-1/messages'
            && str_contains($request['content'], 'Mensajes entregados: 2')
            && ! str_contains($request['content'], 'Bruno'));
    }

    public function test_it_records_failed_dms_and_includes_them_in_the_administrator_notice(): void
    {
        config(['services.discord.bot_token' => 'test-token']);
        Storage::fake('local');
        $anaImagePath = UploadedFile::fake()->image('ana-chest.png')->store('secret-santa', 'local');
        $brunoImagePath = UploadedFile::fake()->image('bruno-chest.png')->store('secret-santa', 'local');
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/users/@me/channels')) {
                return Http::response(['id' => 'dm-'.$request['recipient_id']], 200);
            }

            if ($request->url() === 'https://discord.com/api/v10/channels/dm-ana-1/messages') {
                return Http::response(['message' => 'Cannot send messages to this user'], 403);
            }

            return Http::response(['id' => 'message-1'], 200);
        });

        $event = GuildEvent::create([
            'type' => 'secret_santa',
            'name' => 'Prueba de entrega parcial',
            'admin_discord_user_id' => 'admin-1',
            'status' => 'sending',
            'admin_notification_status' => 'pending',
        ]);
        $event->participants()->createMany([
            [
                'participant_name' => 'Ana',
                'recipient_name' => 'Bruno',
                'participant_discord_user_id' => 'ana-1',
                'recipient_discord_user_id' => 'bruno-1',
                'location_image_path' => $anaImagePath,
                'delivery_status' => 'pending',
            ],
            [
                'participant_name' => 'Bruno',
                'recipient_name' => 'Ana',
                'participant_discord_user_id' => 'bruno-1',
                'recipient_discord_user_id' => 'ana-1',
                'location_image_path' => $brunoImagePath,
                'delivery_status' => 'pending',
            ],
        ]);

        SendSecretSantaMessages::dispatchSync($event->id);

        $event->refresh();
        self::assertSame('completed_with_errors', $event->status);
        self::assertSame('sent', $event->admin_notification_status);
        self::assertSame(1, $event->participants()->where('delivery_status', 'sent')->count());
        self::assertSame(1, $event->participants()->where('delivery_status', 'failed')->count());

        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/dm-admin-1/messages'
            && str_contains($request['content'], 'Mensajes entregados: 1')
            && str_contains($request['content'], 'Mensajes fallidos: 1'));
    }

    private function payload(Request $request): array
    {
        if ($request->isMultipart()) {
            foreach ($request->data() as $part) {
                if (($part['name'] ?? null) === 'payload_json' && is_string($part['contents'] ?? null)) {
                    return json_decode($part['contents'], true, flags: JSON_THROW_ON_ERROR);
                }
            }

            return [];
        }

        return $request->data();
    }

    private function hasImageAttachment(Request $request, string $imageName): bool
    {
        return $request->isMultipart()
            && str_contains($request->body(), 'name="files[0]"')
            && str_contains($request->body(), 'filename="'.$imageName.'"');
    }
}
