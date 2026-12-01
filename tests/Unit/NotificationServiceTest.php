<?php

namespace Tests\Unit;

use App\Services\Discord\NotificationService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NotificationServiceTest extends TestCase
{
    public function test_secret_santa_direct_messages_disable_mentions(): void
    {
        config(['services.discord.bot_token' => 'test-token']);
        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'channel-1'], 200),
            'https://discord.com/api/v10/channels/channel-1/messages' => Http::response(['id' => 'message-1'], 200),
        ]);

        $sent = app(NotificationService::class)->sendDirectMessage('user-1', 'Your secret friend is @everyone', true);

        self::assertTrue($sent);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/channel-1/messages'
            && $request['allowed_mentions'] === ['parse' => []]);
    }

    public function test_it_attaches_the_location_image_to_a_direct_message(): void
    {
        config(['services.discord.bot_token' => 'test-token']);
        Storage::fake('local');
        $imagePath = UploadedFile::fake()->image('chest.png')->store('secret-santa', 'local');
        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'channel-1'], 200),
            'https://discord.com/api/v10/channels/channel-1/messages' => Http::response(['id' => 'message-1'], 200),
        ]);

        $sent = app(NotificationService::class)->sendDirectMessage(
            'user-1',
            'Tu amigo secreto es Participant',
            true,
            Storage::disk('local')->path($imagePath)
        );

        self::assertTrue($sent);
        $imageName = basename($imagePath);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.com/api/v10/channels/channel-1/messages'
            && $request->isMultipart()
            && str_contains($request->body(), 'name="files[0]"')
            && str_contains($request->body(), 'filename="'.$imageName.'"')
            && str_contains($request->body(), '"content":"Tu amigo secreto es Participant"')
            && str_contains($request->body(), '"allowed_mentions":{"parse":[]}')
            && str_contains($request->body(), '"attachments":[{"id":0,"filename":"'.$imageName.'"}]'));
    }

    public function test_it_does_not_send_a_text_only_message_when_the_required_image_is_missing(): void
    {
        config(['services.discord.bot_token' => 'test-token']);
        Storage::fake('local');
        Http::fake();

        $sent = app(NotificationService::class)->sendDirectMessage(
            'user-1',
            'Tu amigo secreto es Participant',
            true,
            Storage::disk('local')->path('secret-santa/missing.png')
        );

        self::assertFalse($sent);
        Http::assertNothingSent();
    }
}
