<?php

use App\ChannelType;
use App\Models\Conversation;
use App\Models\WebhookEvent;
use App\Services\Messaging\SimulatorChannelTransport;
use Database\Seeders\CatalogSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(CatalogSeeder::class);

    config([
        'support.integrations.messenger.driver' => 'simulator',
        'support.integrations.messenger.verify_token' => 'page-verify',
        'support.integrations.messenger.app_secret' => 'page-secret',
    ]);
});

/**
 * @return array<string, mixed>
 */
function messengerPayload(string $senderId, string $text, string $messageId): array
{
    return [
        'object' => 'page',
        'entry' => [[
            'id' => 'page-id',
            'time' => 1700000000,
            'messaging' => [[
                'sender' => ['id' => $senderId],
                'recipient' => ['id' => 'page-id'],
                'timestamp' => 1700000000,
                'message' => [
                    'mid' => $messageId,
                    'text' => $text,
                ],
            ]],
        ]],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function messengerPost(array $payload, string $secret = 'page-secret'): TestResponse
{
    $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return test()->call('POST', '/api/webhooks/messenger', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);
}

test('the messenger webhook verifies the subscription challenge', function () {
    $this->get('/api/webhooks/messenger?hub.mode=subscribe&hub.verify_token=page-verify&hub.challenge=page-challenge')
        ->assertOk()
        ->assertSee('page-challenge');
});

test('the messenger webhook rejects an invalid signature', function () {
    messengerPost(messengerPayload('psid-1', '1', 'mid.invalid'), 'wrong-secret')
        ->assertForbidden();

    expect(Conversation::query()->count())->toBe(0);
});

test('an inbound messenger message creates an anonymous contact and replies', function () {
    messengerPost(messengerPayload('psid-1', '1', 'mid.first'))
        ->assertOk()
        ->assertJsonPath('processed', 1);

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->channel->code)->toBe(ChannelType::MESSENGER->value)
        ->and($conversation->external_contact_id)->toBe('psid-1')
        ->and($conversation->customer->phone)->toBeNull()
        ->and($conversation->customer->name)->toBe('Cliente Messenger')
        ->and($conversation->bot_state['step'])->toBe('service');

    expect(WebhookEvent::query()->firstOrFail()->signature_valid)->toBeTrue();

    $sent = app(SimulatorChannelTransport::class)->sent();

    expect($sent)->not->toBeEmpty()
        ->and($sent[0]['recipient'])->toBe('psid-1');
});

test('echo messages from the page are ignored', function () {
    $payload = messengerPayload('psid-1', 'texto del eco', 'mid.echo');
    $payload['entry'][0]['messaging'][0]['message']['is_echo'] = true;

    messengerPost($payload)->assertOk()->assertJsonPath('processed', 0);

    expect(Conversation::query()->count())->toBe(0);
});
