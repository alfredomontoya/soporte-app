<?php

use App\ConversationStatus;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Modality;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\RequestStatus;
use Database\Seeders\CatalogSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CatalogSeeder::class);
    config(['support.integrations.maps.driver' => 'simulator']);
});

/**
 * @return array<string, mixed>
 */
function chatStart(): array
{
    return test()->postJson('/api/chat')->assertCreated()->json();
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function chatSend(string $token, string $message, array $payload = []): array
{
    return test()->postJson("/api/chat/{$token}/messages", [
        'message' => $message,
        ...$payload,
    ])->assertOk()->json();
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function chatLast(array $payload): array
{
    /** @var list<array<string, mixed>> $messages */
    $messages = $payload['messages'];

    return $messages[array_key_last($messages)];
}

/**
 * Walks the guided flow up to the generated quotation.
 *
 * @return array{0: string, 1: ServiceRequest}
 */
function chatCompleteBranchFlow(): array
{
    $payload = chatStart();
    $token = (string) $payload['token'];
    $category = ServiceCategory::query()->where('name', 'Laptops')->firstOrFail();
    $service = Service::query()->where('name', 'Mantenimiento preventivo de laptop')->firstOrFail();
    $branch = Modality::query()->where('code', 'branch')->firstOrFail();

    chatSend($token, 'category:'.$category->id);
    chatSend($token, 'service:'.$service->id);
    chatSend($token, 'details:continue');
    chatSend($token, 'modality:'.$branch->id);
    chatSend($token, 'quote:continue');
    chatSend($token, 'Ana Pérez');
    chatSend($token, '70012345');
    chatSend($token, 'omitir');
    chatSend($token, 'confirm:yes');

    return [$token, ServiceRequest::query()->firstOrFail()];
}

test('guests can open the chat page', function () {
    $this->withoutVite();

    $this->get(route('chat'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('chat/index'));
});

test('starting a conversation creates a web conversation with a welcome menu', function () {
    $payload = chatStart();

    expect($payload['token'])->toBeString()->not->toBeEmpty()
        ->and($payload['is_bot_active'])->toBeTrue()
        ->and($payload['messages'])->toHaveCount(1)
        ->and($payload['messages'][0]['sender'])->toBe('bot')
        ->and($payload['messages'][0]['kind'])->toBe('menu');

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->channel->code)->toBe('web')
        ->and($conversation->public_token)->toBe($payload['token'])
        ->and($conversation->status)->toBe(ConversationStatus::BOT->value);
});

test('a conversation can be resumed with its token', function () {
    $payload = chatStart();

    $this->getJson('/api/chat/'.$payload['token'])
        ->assertOk()
        ->assertJsonPath('token', $payload['token'])
        ->assertJsonCount(1, 'messages');
});

test('a guest can walk the guided flow and receive a backend quotation', function () {
    [$token, $request] = chatCompleteBranchFlow();

    $quotation = Quotation::query()->firstOrFail();
    $payload = $this->getJson('/api/chat/'.$token)->assertOk()->json();
    $last = chatLast($payload);

    expect($last['kind'])->toBe('completed')
        ->and($payload['request_code'])->toBe($request->code)
        ->and($request->status)->toBe(RequestStatus::QUOTED->value)
        ->and($request->items)->toHaveCount(1)
        ->and($quotation->service_request_id)->toBe($request->id)
        ->and((float) $quotation->total)->toBeGreaterThan(0)
        ->and($quotation->created_by)->toBeNull()
        ->and($request->customer->name)->toBe('Ana Pérez')
        ->and($request->customer->phone)->toBe('70012345');
});

test('home modality charges transport and the home visit fee', function () {
    $payload = chatStart();
    $token = (string) $payload['token'];
    $category = ServiceCategory::query()->where('name', 'Laptops')->firstOrFail();
    $service = Service::query()->where('name', 'Mantenimiento preventivo de laptop')->firstOrFail();
    $home = Modality::query()->where('code', 'home')->firstOrFail();

    chatSend($token, 'category:'.$category->id);
    chatSend($token, 'service:'.$service->id);
    chatSend($token, 'details:continue');

    $reply = chatSend($token, 'modality:'.$home->id);
    expect(chatLast($reply)['kind'])->toBe('address');

    $reply = chatSend($token, 'Av. Siempre Viva 123', [
        'latitude' => -17.7833,
        'longitude' => -63.1821,
    ]);
    $last = chatLast($reply);

    expect($last['kind'])->toBe('quote')
        ->and($last['body'])->toContain('Transporte')
        ->and($last['body'])->toContain('Visita a domicilio');

    chatSend($token, 'quote:continue');
    chatSend($token, 'Ana Pérez');
    chatSend($token, '70012345');
    chatSend($token, 'omitir');
    chatSend($token, 'confirm:yes');

    $quotation = Quotation::query()->firstOrFail();

    expect((float) $quotation->transport_total)->toBeGreaterThan(0)
        ->and((float) $quotation->home_visit_total)->toBeGreaterThan(0);
});

test('requesting a human stops the automatic replies', function () {
    $payload = chatStart();
    $token = (string) $payload['token'];

    $human = $this->postJson("/api/chat/{$token}/human")->assertOk()->json();

    expect($human['is_bot_active'])->toBeFalse()
        ->and($human['status'])->toBe(ConversationStatus::HUMAN_REQUESTED->value);

    $before = count($human['messages']);
    $after = chatSend($token, 'Hola, necesito ayuda con mi laptop');

    expect($after['messages'])->toHaveCount($before + 1)
        ->and(chatLast($after)['sender'])->toBe('customer');
});

test('a guest can look up the status of a finished request', function () {
    [$token, $request] = chatCompleteBranchFlow();

    $reply = chatSend($token, 'menu:lookup');
    expect(chatLast($reply)['kind'])->toBe('lookup');

    $reply = chatSend($token, $request->code);
    $body = chatLast($reply)['body'];

    expect($body)->toContain($request->code)
        ->and($body)->toContain('Cotizada');
});

test('a conversation cannot look up a request that belongs to another customer', function () {
    [, $request] = chatCompleteBranchFlow();
    $quotation = Quotation::query()->firstOrFail();

    $otherConversation = chatStart();
    chatSend($otherConversation['token'], 'menu:lookup');
    $reply = chatSend($otherConversation['token'], $request->code);
    $body = chatLast($reply)['body'];

    expect($body)->not->toContain('Estado:')
        ->and($body)->not->toContain($quotation->code)
        ->and($body)->not->toContain((string) $quotation->total)
        ->and($body)->toContain('No encontré');
});

test('authenticated customers are linked to their profile', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->for($user)->create();

    $payload = $this->actingAs($user)->postJson('/api/chat')->assertCreated()->json();
    $conversation = Conversation::query()
        ->where('public_token', $payload['token'])
        ->firstOrFail();

    expect($conversation->customer_id)->toBe($customer->id);
});

test('unknown tokens are rejected', function () {
    $this->getJson('/api/chat/unknown-token')->assertNotFound();
    $this->postJson('/api/chat/unknown-token/messages', [
        'message' => 'hola',
    ])->assertNotFound();
});

test('messages are required and bounded', function () {
    $payload = chatStart();

    $this->postJson("/api/chat/{$payload['token']}/messages", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');

    $this->postJson("/api/chat/{$payload['token']}/messages", [
        'message' => str_repeat('a', 2001),
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');
});
