<?php

use App\Models\Message;
use App\Models\Quotation;
use App\Models\Service;
use App\Models\ServiceRequest;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(CatalogSeeder::class);
    config([
        'support.ai_support.enabled' => true,
        'support.ai_support.driver' => 'gemini',
        'support.ai_support.gemini.key' => 'test-key',
    ]);
});

dataset('ai provider failure', [
    'rate limited' => fn () => Http::response([], 429),
    'server error' => fn () => Http::response([], 500),
    'connection failure' => fn () => Http::failedConnection(),
]);

/**
 * @return array<string, mixed>
 */
function aiStart(): array
{
    return test()->postJson('/api/chat')->assertCreated()->json();
}

/**
 * @return array<string, mixed>
 */
function aiSend(string $token, string $message): array
{
    return test()->postJson("/api/chat/{$token}/messages", [
        'message' => $message,
    ])->assertOk()->json();
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function aiLast(array $payload): array
{
    /** @var list<array<string, mixed>> $messages */
    $messages = $payload['messages'];

    return $messages[array_key_last($messages)];
}

/**
 * @param  list<string>  $services
 * @return array<string, mixed>
 */
function aiGeminiPayload(string $answer, array $services = []): array
{
    return [
        'candidates' => [[
            'content' => [
                'role' => 'model',
                'parts' => [[
                    'text' => json_encode([
                        'answer' => $answer,
                        'services' => $services,
                    ], JSON_UNESCAPED_UNICODE),
                ]],
            ],
        ]],
    ];
}

/**
 * @param  array<string, mixed>  $message
 * @return list<string>
 */
function aiOptionValues(array $message): array
{
    return array_column($message['options'], 'value');
}

test('the menu offers the technical assistant and opens it on request', function () {
    $start = aiStart();
    $token = (string) $start['token'];

    expect(aiOptionValues($start['messages'][0]))->toContain('menu:ai');

    $last = aiLast(aiSend($token, 'menu:ai'));

    expect($last['kind'])->toBe('ai')
        ->and($last['body'])->toContain('Modo asistente técnico activado');
});

test('answers a technical question and stores the answer as an AI message', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(
            aiGeminiPayload('1. Revisa el cable USB y selecciona la impresora como predeterminada.', ['Configuracion de impresora']),
        ),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');

    $last = aiLast(aiSend($token, '¿Cómo configuro una impresora?'));

    expect($last['kind'])->toBe('ai')
        ->and($last['body'])->toContain('Revisa el cable USB')
        ->and(aiOptionValues($last))->toContain('ai:services');

    Http::assertSentCount(1);

    $message = Message::query()->latest('id')->firstOrFail();

    expect($message->metadata['kind'])->toBe('ai');
});

test('rejects off-topic questions without calling the provider', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([], 500),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');

    $last = aiLast(aiSend($token, '¿Quién ganó el partido de fútbol?'));

    expect($last['kind'])->toBe('ai')
        ->and($last['body'])->toContain('Solo puedo ayudarte con problemas técnicos');

    Http::assertNothingSent();
});

test('rejects questions longer than the configured limit', function () {
    config(['support.ai_support.max_question_chars' => 40]);

    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([], 500),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');

    $last = aiLast(aiSend($token, str_repeat('Configura la impresora ', 10)));

    expect($last['body'])->toContain('Tu pregunta es muy larga');

    Http::assertNothingSent();
});

test('falls back to curated guidance when the provider fails and stays usable', function (callable $failure) {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => $failure(),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');

    $last = aiLast(aiSend($token, '¿Cómo conecto el router?'));

    expect($last['kind'])->toBe('ai')
        ->and($last['body'])->toContain('No pude completar la respuesta')
        ->and($last['body'])->toContain('Reinicia el módem y el router')
        ->and(aiOptionValues($last))->toContain('menu:human');

    $next = aiLast(aiSend($token, '¿Cómo conecto una impresora?'));

    expect($next['body'])->toContain('No pude completar la respuesta');

    Http::assertSentCount(2);
})->with('ai provider failure');

test('stops answering after the per-conversation limit', function () {
    config(['support.ai_support.max_per_conversation' => 1]);

    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(
            aiGeminiPayload('1. Revisa el cable de red del router.'),
        ),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');
    aiSend($token, '¿Cómo conecto el router?');

    $last = aiLast(aiSend($token, '¿Y la impresora?'));

    expect($last['body'])->toContain('Alcanzaste el límite de consultas');

    Http::assertSentCount(1);
});

test('discards service slugs invented by the provider', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(
            aiGeminiPayload('1. Revisa el cable USB.', ['servicio-inexistente']),
        ),
    ]);

    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');

    $last = aiLast(aiSend($token, '¿Cómo configuro una impresora?'));

    expect(aiOptionValues($last))->not->toContain('ai:services');
});

test('sends suggested services to the normal flow without creating requests or quotations', function () {
    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response(
            aiGeminiPayload('1. Revisa el cable USB.', ['servicio-inexistente', 'Configuracion de impresora']),
        ),
    ]);

    $service = Service::query()->where('slug', 'Configuracion de impresora')->firstOrFail();
    $token = (string) aiStart()['token'];
    aiSend($token, 'menu:ai');
    aiSend($token, '¿Cómo configuro una impresora?');

    $last = aiLast(aiSend($token, 'ai:services'));

    expect($last['kind'])->toBe('services')
        ->and(aiOptionValues($last))->toContain('service:'.$service->id)
        ->and(ServiceRequest::query()->count())->toBe(0)
        ->and(Quotation::query()->count())->toBe(0);
});

test('hides the assistant when it is disabled', function () {
    config(['support.ai_support.enabled' => false]);

    Http::preventStrayRequests();
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([], 500),
    ]);

    $start = aiStart();
    $token = (string) $start['token'];

    expect(aiOptionValues($start['messages'][0]))->not->toContain('menu:ai');

    $last = aiLast(aiSend($token, 'menu:ai'));

    expect($last['body'])->toContain('No encontré esa categoría');

    Http::assertNothingSent();
});
