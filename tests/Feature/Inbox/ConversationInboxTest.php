<?php

use App\ConversationStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickResponse;
use App\Models\User;
use App\Notifications\ConversationAssigned;
use App\Notifications\HumanSupportRequested;
use App\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function inboxAdmin(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(Role::ADMIN->value);

    return $admin;
}

function inboxTechnician(): User
{
    $technician = User::factory()->create();
    $technician->assignRole(Role::TECHNICIAN->value);

    return $technician;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function inboxConversation(array $attributes = []): Conversation
{
    return Conversation::factory()->create([
        'status' => ConversationStatus::HUMAN_REQUESTED->value,
        'priority' => 'high',
        'public_token' => Str::random(48),
        ...$attributes,
    ]);
}

function inboxMessage(
    Conversation $conversation,
    string $senderType = 'customer',
    string $body = 'Necesito ayuda con mi equipo',
): Message {
    return $conversation->messages()->create([
        'sender_type' => $senderType,
        'body' => $body,
        'is_read' => false,
        'sent_at' => now(),
    ]);
}

test('the inbox lists every conversation for administrators with pending indicators', function () {
    $admin = inboxAdmin();
    $technician = inboxTechnician();
    $pending = inboxConversation();
    $assigned = inboxConversation([
        'status' => ConversationStatus::ASSIGNED->value,
        'assigned_to' => $technician->id,
    ]);
    inboxMessage($pending);
    inboxMessage($assigned);

    $this->actingAs($admin)
        ->getJson(route('api.conversations.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('summary.pending', 1)
        ->assertJsonPath('summary.mine', 0)
        ->assertJsonPath('summary.unread', 2)
        ->assertJsonPath('data.0.id', $pending->id)
        ->assertJsonPath('data.0.unread_count', 1)
        ->assertJsonPath('data.0.last_message.body', 'Necesito ayuda con mi equipo');
});

test('technicians see unassigned requests and their own conversations only', function () {
    $technician = inboxTechnician();
    $other = inboxTechnician();
    $pending = inboxConversation();
    $own = inboxConversation(['assigned_to' => $technician->id]);
    $foreign = inboxConversation(['assigned_to' => $other->id]);

    $response = $this->actingAs($technician)
        ->getJson(route('api.conversations.index'))
        ->assertOk()
        ->json('data');

    expect(array_column($response, 'id'))->toContain($pending->id, $own->id)
        ->not->toContain($foreign->id);
});

test('a technician can claim an unassigned conversation', function () {
    $technician = inboxTechnician();
    $conversation = inboxConversation();

    $this->actingAs($technician)
        ->postJson(route('api.conversations.accept', $conversation))
        ->assertOk()
        ->assertJsonPath('status', ConversationStatus::ASSIGNED->value)
        ->assertJsonPath('assigned_to', $technician->id);

    expect($conversation->refresh()->assigned_to)->toBe($technician->id)
        ->and($conversation->assignments()->whereNull('released_at')->count())->toBe(1);
});

test('a technician cannot claim a conversation assigned to someone else', function () {
    $technician = inboxTechnician();
    $other = inboxTechnician();
    $conversation = inboxConversation(['assigned_to' => $other->id]);

    $this->actingAs($technician)
        ->postJson(route('api.conversations.accept', $conversation))
        ->assertForbidden();
});

test('an administrator can assign a conversation and the assignee is notified', function () {
    $admin = inboxAdmin();
    $technician = inboxTechnician();
    $conversation = inboxConversation();

    $this->actingAs($admin)
        ->postJson(route('api.conversations.assign', $conversation), [
            'user_id' => $technician->id,
        ])
        ->assertOk()
        ->assertJsonPath('assigned_to', $technician->id)
        ->assertJsonPath('assignee.name', $technician->name);

    expect($conversation->refresh()->status)->toBe(ConversationStatus::ASSIGNED->value)
        ->and($conversation->assignments()->whereNull('released_at')->value('assigned_by'))->toBe($admin->id)
        ->and($technician->notifications()->count())->toBe(1);
});

test('only users who can answer conversations can be assigned', function () {
    $admin = inboxAdmin();
    $customerUser = User::factory()->create();
    $customerUser->assignRole(Role::CUSTOMER->value);
    $conversation = inboxConversation();

    $this->actingAs($admin)
        ->postJson(route('api.conversations.assign', $conversation), [
            'user_id' => $customerUser->id,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('user_id');
});

test('replying claims the conversation and marks customer messages as read', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation();
    inboxMessage($conversation);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.messages', $conversation), [
            'message' => 'Estamos revisando tu caso.',
        ])
        ->assertOk()
        ->assertJsonPath('status', ConversationStatus::IN_PROGRESS->value)
        ->assertJsonPath('assigned_to', $admin->id)
        ->assertJsonPath('unread_count', 0);

    expect($conversation->refresh()->assigned_to)->toBe($admin->id)
        ->and($conversation->messages()->where('sender_type', 'agent')->count())->toBe(1)
        ->and($conversation->messages()->where('sender_type', 'customer')->where('is_read', false)->count())->toBe(0);
});

test('a technician cannot reply to an unassigned conversation', function () {
    $technician = inboxTechnician();
    $conversation = inboxConversation();

    $this->actingAs($technician)
        ->postJson(route('api.conversations.messages', $conversation), [
            'message' => 'Hola',
        ])
        ->assertForbidden();
});

test('an administrator can close a conversation and release its assignment', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation(['assigned_to' => $admin->id]);
    $conversation->assignments()->create([
        'user_id' => $admin->id,
        'assigned_by' => $admin->id,
        'assigned_at' => now(),
    ]);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.close', $conversation))
        ->assertOk()
        ->assertJsonPath('status', ConversationStatus::CLOSED->value);

    expect($conversation->refresh()->closed_at)->not->toBeNull()
        ->and($conversation->assignments()->whereNull('released_at')->count())->toBe(0);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.messages', $conversation), [
            'message' => 'Mensaje tardío',
        ])
        ->assertForbidden();
});

test('returning a conversation to the bot resets the flow and releases the agent', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation(['assigned_to' => $admin->id]);
    $conversation->assignments()->create([
        'user_id' => $admin->id,
        'assigned_by' => $admin->id,
        'assigned_at' => now(),
    ]);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.return-to-bot', $conversation))
        ->assertOk()
        ->assertJsonPath('status', ConversationStatus::BOT->value)
        ->assertJsonPath('assigned_to', null);

    $conversation->refresh();

    expect($conversation->bot_state['step'])->toBe('category')
        ->and($conversation->assignments()->whereNull('released_at')->count())->toBe(0)
        ->and($conversation->messages()->latest('id')->value('sender_type'))->toBe('bot');
});

test('opening a conversation can mark its customer messages as read', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation();
    inboxMessage($conversation);
    inboxMessage($conversation);

    $this->actingAs($admin)
        ->postJson(route('api.conversations.read', $conversation))
        ->assertOk()
        ->assertJsonPath('updated', 2);

    expect($conversation->messages()->where('is_read', false)->count())->toBe(0);
});

test('administrators manage quick responses while technicians only read them', function () {
    $admin = inboxAdmin();
    $technician = inboxTechnician();

    $created = $this->actingAs($admin)
        ->postJson(route('api.quick-responses.store'), [
            'title' => 'Saludo inicial',
            'body' => 'Hola, ¿en qué podemos ayudarte?',
        ])
        ->assertCreated()
        ->assertJsonPath('title', 'Saludo inicial')
        ->json();

    $this->actingAs($technician)
        ->getJson(route('api.quick-responses.index'))
        ->assertOk()
        ->assertJsonCount(1);

    $this->actingAs($technician)
        ->postJson(route('api.quick-responses.store'), [
            'title' => 'No permitido',
            'body' => 'No debería crearse',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->patchJson(route('api.quick-responses.update', $created['id']), [
            'body' => 'Hola, cuéntanos tu caso.',
        ])
        ->assertOk()
        ->assertJsonPath('body', 'Hola, cuéntanos tu caso.');

    $this->actingAs($admin)
        ->deleteJson(route('api.quick-responses.destroy', $created['id']))
        ->assertOk()
        ->assertJsonPath('is_active', false);

    expect(QuickResponse::query()->find($created['id'])?->is_active)->toBeFalse();
});

test('the notification center lists and marks notifications as read', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation();
    $admin->notify(new HumanSupportRequested($conversation));

    $payload = $this->actingAs($admin)
        ->getJson(route('api.notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonCount(1, 'data')
        ->json();

    $notificationId = $payload['data'][0]['id'];

    $this->actingAs($admin)
        ->postJson(route('api.notifications.read', $notificationId))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($admin->unreadNotifications()->count())->toBe(0);
});

test('users cannot read notifications that belong to someone else', function () {
    $admin = inboxAdmin();
    $technician = inboxTechnician();
    $conversation = inboxConversation();
    $admin->notify(new HumanSupportRequested($conversation));

    $notification = $admin->notifications()->firstOrFail();

    $this->actingAs($technician)
        ->postJson(route('api.notifications.read', $notification->id))
        ->assertNotFound();
});

test('marking all notifications as read clears the unread badge', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation();
    $admin->notify(new HumanSupportRequested($conversation));
    $admin->notify(new ConversationAssigned($conversation));

    $this->actingAs($admin)
        ->postJson(route('api.notifications.read-all'))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($admin->unreadNotifications()->count())->toBe(0);
});

test('requesting human support notifies every active support agent', function () {
    $admin = inboxAdmin();
    $technician = inboxTechnician();
    $conversation = inboxConversation([
        'status' => ConversationStatus::BOT->value,
        'bot_state' => ['step' => 'category'],
    ]);

    $this->postJson('/api/chat/'.$conversation->public_token.'/human')
        ->assertOk()
        ->assertJsonPath('status', ConversationStatus::HUMAN_REQUESTED->value);

    expect($admin->notifications()->count())->toBe(1)
        ->and($technician->notifications()->count())->toBe(1);
});

test('customer replies notify the assigned technician', function () {
    $technician = inboxTechnician();
    $conversation = inboxConversation([
        'status' => ConversationStatus::ASSIGNED->value,
        'assigned_to' => $technician->id,
        'bot_state' => ['step' => 'human'],
    ]);

    $this->postJson('/api/chat/'.$conversation->public_token.'/messages', [
        'message' => 'Sigo esperando una respuesta.',
    ])->assertOk();

    expect($technician->notifications()->count())->toBe(1);
});

test('the inbox page is available to support staff and closed to customers', function () {
    $this->withoutVite();
    $admin = inboxAdmin();
    $technician = inboxTechnician();
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);

    $this->actingAs($admin)->get(route('inbox.index'))->assertOk();
    $this->actingAs($technician)->get(route('inbox.index'))->assertOk();
    $this->actingAs($customer)->get(route('inbox.index'))->assertForbidden();
});

test('the notification center page is available to authenticated users', function () {
    $this->withoutVite();
    $admin = inboxAdmin();

    $this->actingAs($admin)
        ->get(route('notifications.index'))
        ->assertOk();
});

test('a conversation can be filtered by search and status', function () {
    $admin = inboxAdmin();
    $conversation = inboxConversation();
    $conversation->customer()->update(['name' => 'María Quispe']);
    inboxConversation(['status' => ConversationStatus::CLOSED->value]);

    $this->actingAs($admin)
        ->getJson(route('api.conversations.index', [
            'search' => 'María',
            'status' => ConversationStatus::HUMAN_REQUESTED->value,
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $conversation->id);
});

test('a customer cannot access staff conversation endpoints', function () {
    $customer = User::factory()->create();
    $customer->assignRole(Role::CUSTOMER->value);
    $conversation = inboxConversation();

    $this->actingAs($customer)
        ->getJson(route('api.conversations.index'))
        ->assertForbidden();

    $this->actingAs($customer)
        ->postJson(route('api.conversations.accept', $conversation))
        ->assertForbidden();
});
