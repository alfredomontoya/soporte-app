<?php

use App\ChannelType;
use App\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Role;
use App\Services\Messaging\SimulatorChannelTransport;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(CatalogSeeder::class);

    config([
        'support.integrations.whatsapp.driver' => 'simulator',
        'support.integrations.whatsapp.verify_token' => 'verify-me',
        'support.integrations.whatsapp.app_secret' => 'app-secret',
    ]);
});

/**
 * @return array<string, mixed>
 */
function whatsAppPayload(string $from, string $text, string $messageId, string $name = 'Ana Pérez'): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => 'waba-id',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => [
                        'display_phone_number' => '59100000000',
                        'phone_number_id' => 'phone-id',
                    ],
                    'contacts' => [[
                        'profile' => ['name' => $name],
                        'wa_id' => $from,
                    ]],
                    'messages' => [[
                        'from' => $from,
                        'id' => $messageId,
                        'timestamp' => '1700000000',
                        'type' => 'text',
                        'text' => ['body' => $text],
                    ]],
                ],
            ]],
        ]],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function whatsAppPost(array $payload, string $secret = 'app-secret'): TestResponse
{
    $body = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return test()->call('POST', '/api/webhooks/whatsapp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);
}

test('the whatsapp webhook verifies the subscription challenge', function () {
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=challenge-123')
        ->assertOk()
        ->assertSee('challenge-123');
});

test('the whatsapp webhook rejects a wrong verification token', function () {
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=challenge-123')
        ->assertForbidden();
});

test('the whatsapp webhook rejects an invalid signature', function () {
    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.invalid'), 'another-secret')
        ->assertForbidden();

    expect(Conversation::query()->count())->toBe(0)
        ->and(WebhookEvent::query()->count())->toBe(0);
});

test('an inbound whatsapp message creates the contact, conversation and bot reply', function () {
    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.first'))
        ->assertOk()
        ->assertJsonPath('processed', 1);

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->channel->code)->toBe(ChannelType::WHATSAPP->value)
        ->and($conversation->external_contact_id)->toBe('59170012345')
        ->and($conversation->customer->name)->toBe('Ana Pérez')
        ->and($conversation->customer->phone)->toBe('59170012345')
        ->and($conversation->bot_state['step'])->toBe('service')
        ->and($conversation->messages()->where('sender_type', 'customer')->firstOrFail()->external_id)->toBe('wamid.first');

    $event = WebhookEvent::query()->firstOrFail();

    expect($event->channel)->toBe(ChannelType::WHATSAPP->value)
        ->and($event->external_id)->toBe('wamid.first')
        ->and($event->signature_valid)->toBeTrue()
        ->and($event->processed_at)->not->toBeNull();

    $sent = app(SimulatorChannelTransport::class)->sent();

    expect($sent)->not->toBeEmpty()
        ->and($sent[0]['recipient'])->toBe('59170012345')
        ->and($sent[0]['body'])->toContain('asistente virtual');
});

test('a retried whatsapp event is acknowledged without duplicating messages', function () {
    $payload = whatsAppPayload('59170012345', '1', 'wamid.retry');

    whatsAppPost($payload)->assertOk()->assertJsonPath('processed', 1);

    $conversation = Conversation::query()->firstOrFail();
    $messages = $conversation->messages()->count();
    $sent = count(app(SimulatorChannelTransport::class)->sent());

    whatsAppPost($payload)->assertOk()->assertJsonPath('processed', 0);

    expect($conversation->messages()->count())->toBe($messages)
        ->and(WebhookEvent::query()->count())->toBe(1)
        ->and(count(app(SimulatorChannelTransport::class)->sent()))->toBe($sent);
});

test('a second whatsapp message reuses the open conversation', function () {
    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.one'))->assertOk();
    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.two'))->assertOk();

    expect(Conversation::query()->count())->toBe(1)
        ->and(Conversation::query()->firstOrFail()->messages()->where('sender_type', 'customer')->count())->toBe(2);
});

test('a new inbound whatsapp message after closure starts a fresh conversation', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.before-close'))
        ->assertOk()
        ->assertJsonPath('processed', 1);

    $original = Conversation::query()->firstOrFail();

    $this->actingAs($admin)
        ->postJson(route('api.conversations.close', $original))
        ->assertOk();

    expect($original->refresh()->status)->toBe(ConversationStatus::CLOSED->value);

    whatsAppPost(whatsAppPayload('59170012345', '1', 'wamid.after-close'))
        ->assertOk()
        ->assertJsonPath('processed', 1);

    expect(Conversation::query()->count())->toBe(2)
        ->and(Conversation::query()->where('status', ConversationStatus::BOT->value)->count())->toBe(1)
        ->and(Conversation::query()->where('status', ConversationStatus::CLOSED->value)->count())->toBe(1)
        ->and($original->refresh()->status)->toBe(ConversationStatus::CLOSED->value);
});
