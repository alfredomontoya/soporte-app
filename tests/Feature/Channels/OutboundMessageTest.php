<?php

use App\ChannelType;
use App\ConversationStatus;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\User;
use App\Role;
use App\Services\Messaging\OutboundMessenger;
use App\Services\Messaging\SimulatorChannelTransport;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->seed(CatalogSeeder::class));

function outboundChannel(string $code): Channel
{
    return Channel::query()->where('code', $code)->firstOrFail();
}

function outboundConversation(string $channelCode, string $recipient): Conversation
{
    return Conversation::factory()->create([
        'channel_id' => outboundChannel($channelCode)->id,
        'external_contact_id' => $recipient,
        'status' => ConversationStatus::BOT->value,
    ]);
}

test('the simulator records outbound whatsapp messages', function () {
    config(['support.integrations.whatsapp.driver' => 'simulator']);

    $conversation = outboundConversation(ChannelType::WHATSAPP->value, '59170012345');

    $sent = app(OutboundMessenger::class)->send($conversation->load('channel'), 'Hola desde el bot');

    expect($sent)->toBeTrue();

    $messages = app(SimulatorChannelTransport::class)->sent();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['recipient'])->toBe('59170012345')
        ->and($messages[0]['body'])->toBe('Hola desde el bot');
});

test('web conversations never call an external transport', function () {
    $conversation = Conversation::factory()->create([
        'channel_id' => outboundChannel(ChannelType::WEB->value)->id,
    ]);

    $sent = app(OutboundMessenger::class)->send($conversation->load('channel'), 'Hola');

    expect($sent)->toBeFalse()
        ->and(app(SimulatorChannelTransport::class)->sent())->toBeEmpty();
});

test('the whatsapp driver posts to the graph api when configured', function () {
    config([
        'support.integrations.whatsapp.driver' => 'cloud',
        'support.integrations.whatsapp.token' => 'whatsapp-token',
        'support.integrations.whatsapp.phone_number_id' => 'phone-1',
        'support.integrations.whatsapp.graph_version' => 'v21.0',
    ]);
    Http::fake();

    $conversation = outboundConversation(ChannelType::WHATSAPP->value, '59170012345');

    expect(app(OutboundMessenger::class)->send($conversation->load('channel'), 'Hola'))->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->url() === 'https://graph.facebook.com/v21.0/phone-1/messages'
            && $request->method() === 'POST'
            && $data['messaging_product'] === 'whatsapp'
            && $data['to'] === '59170012345'
            && $data['text']['body'] === 'Hola';
    });
});

test('the messenger driver posts to the graph api when configured', function () {
    config([
        'support.integrations.messenger.driver' => 'graph',
        'support.integrations.messenger.token' => 'page-token',
        'support.integrations.messenger.page_id' => 'page-1',
        'support.integrations.messenger.graph_version' => 'v21.0',
    ]);
    Http::fake();

    $conversation = outboundConversation(ChannelType::MESSENGER->value, 'psid-1');

    expect(app(OutboundMessenger::class)->send($conversation->load('channel'), 'Hola'))->toBeTrue();

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        return $request->url() === 'https://graph.facebook.com/v21.0/page-1/messages'
            && $request->method() === 'POST'
            && $data['access_token'] === 'page-token'
            && json_decode((string) $data['recipient'], true) === ['id' => 'psid-1']
            && json_decode((string) $data['message'], true) === ['text' => 'Hola'];
    });
});

test('an agent reply is delivered to the external conversation', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    config(['support.integrations.whatsapp.driver' => 'simulator']);

    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    $conversation = outboundConversation(ChannelType::WHATSAPP->value, '59170012345');
    $conversation->update([
        'status' => ConversationStatus::IN_PROGRESS->value,
        'assigned_to' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.messages', $conversation), [
            'message' => 'Estamos revisando tu equipo.',
        ])
        ->assertOk();

    $messages = app(SimulatorChannelTransport::class)->sent();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['recipient'])->toBe('59170012345')
        ->and($messages[0]['body'])->toBe('Estamos revisando tu equipo.');
});
