<?php

namespace App\Services\Chatbot;

use App\Actions\Quotations\CreateQuotationAction;
use App\Actions\ServiceRequests\CreateServiceRequestAction;
use App\ChannelType;
use App\Contracts\AiSupportProvider;
use App\ConversationStatus;
use App\Data\QuotationCalculation;
use App\Data\QuotationCalculationInput;
use App\Exceptions\PricingException;
use App\Models\Branch;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Message;
use App\Models\Modality;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\CustomerMessageReceived;
use App\Notifications\HumanSupportRequested;
use App\RequestStatus;
use App\Services\Messaging\InboundMessageProcessor;
use App\Services\Messaging\OutboundMessenger;
use App\Services\Pricing\QuotationEngine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * Deterministic, persistent conversation engine shared by every channel.
 *
 * The flow only asks questions and stores identifiers. Every amount is
 * calculated by {@see QuotationEngine}; the chatbot never receives prices
 * from the browser. The state lives in `conversations.bot_state`, so a
 * customer can leave and resume exactly where they stopped.
 */
class ChatbotEngine
{
    private const STEP_CATEGORY = 'category';

    private const STEP_SERVICE = 'service';

    private const STEP_SERVICE_DETAILS = 'service_details';

    private const STEP_MODALITY = 'modality';

    private const STEP_ADDRESS = 'address';

    private const STEP_QUOTE = 'quote';

    private const STEP_CUSTOMER_NAME = 'customer_name';

    private const STEP_CUSTOMER_PHONE = 'customer_phone';

    private const STEP_CUSTOMER_EMAIL = 'customer_email';

    private const STEP_CONFIRM = 'confirm';

    private const STEP_COMPLETED = 'completed';

    private const STEP_LOOKUP = 'lookup';

    private const STEP_HUMAN = 'human';

    private const STEP_AI_ASSISTANT = 'ai_assistant';

    public function __construct(
        private QuotationEngine $engine,
        private CreateServiceRequestAction $createRequest,
        private CreateQuotationAction $createQuotation,
        private OutboundMessenger $outbound,
        private AiSupportProvider $aiProvider,
        private SupportGuard $supportGuard,
        private SupportKnowledge $supportKnowledge,
    ) {}

    /** Opens a new web conversation and sends the welcome menu. */
    public function start(?User $user = null): Conversation
    {
        $channel = Channel::query()->firstOrCreate(
            ['code' => ChannelType::WEB->value],
            ['name' => 'Web', 'is_active' => true],
        );

        return $this->startOnChannel($channel, $this->resolveCustomer($user));
    }

    /**
     * Opens a conversation on any channel. External contacts are identified by
     * their provider id (WhatsApp wa_id or Messenger PSID) instead of a user.
     */
    public function startOnChannel(
        Channel $channel,
        Customer $customer,
        ?string $externalContactId = null,
    ): Conversation {
        $conversation = Conversation::query()->create([
            'public_token' => Str::random(48),
            'customer_id' => $customer->id,
            'channel_id' => $channel->id,
            'external_contact_id' => $externalContactId,
            'status' => ConversationStatus::BOT->value,
            'priority' => 'normal',
            'bot_state' => [
                'step' => self::STEP_CATEGORY,
                'customer' => [
                    'name' => in_array($customer->name, ['Cliente web', 'Cliente WhatsApp', 'Cliente Messenger'], true)
                        ? null
                        : $customer->name,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                ],
            ],
            'last_message_at' => Date::now(),
        ]);

        $this->say(
            $conversation,
            "¡Hola! Soy el asistente virtual de soporte técnico.\n¿Qué tipo de equipo necesitas atender?",
            $this->mainMenuOptions(),
            'menu',
        );

        return $conversation->refresh()->load('messages');
    }

    /**
     * Applies one inbound message and returns the conversation with its history.
     *
     * While a human owns the conversation (`human_requested`, `assigned`,
     * `in_progress`) the bot stores the message but never answers automatically.
     */
    public function handle(
        Conversation $conversation,
        string $message,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $externalMessageId = null,
    ): Conversation {
        $text = trim($message);

        if ($text === '') {
            return $conversation->refresh()->load('messages');
        }

        // Provider retries can reach the engine after the event was stored but
        // before it was marked as processed; never duplicate the customer text.
        if ($externalMessageId !== null
            && Message::query()->where('external_id', $externalMessageId)->exists()) {
            return $conversation->refresh()->load('messages');
        }

        $this->recordInbound($conversation, $text, $externalMessageId);

        if ($conversation->status !== ConversationStatus::BOT->value) {
            $this->notifyAssignee($conversation);

            return $conversation->refresh()->load('messages');
        }

        $state = $this->state($conversation);
        $step = is_string($state['step'] ?? null) ? $state['step'] : self::STEP_CATEGORY;

        try {
            match ($step) {
                self::STEP_CATEGORY => $this->handleCategory($conversation, $text),
                self::STEP_SERVICE => $this->handleService($conversation, $text),
                self::STEP_SERVICE_DETAILS => $this->handleServiceDetails($conversation, $text),
                self::STEP_MODALITY => $this->handleModality($conversation, $text),
                self::STEP_ADDRESS => $this->handleAddress($conversation, $text, $latitude, $longitude),
                self::STEP_QUOTE => $this->handleQuote($conversation, $text),
                self::STEP_CUSTOMER_NAME => $this->handleCustomerName($conversation, $text),
                self::STEP_CUSTOMER_PHONE => $this->handleCustomerPhone($conversation, $text),
                self::STEP_CUSTOMER_EMAIL => $this->handleCustomerEmail($conversation, $text),
                self::STEP_CONFIRM => $this->handleConfirm($conversation, $text),
                self::STEP_COMPLETED => $this->handleCompleted($conversation, $text),
                self::STEP_LOOKUP => $this->handleLookup($conversation, $text),
                self::STEP_HUMAN => $this->say(
                    $conversation,
                    'Tu conversación está en manos de un asesor. Te responderemos por este mismo chat.',
                ),
                self::STEP_AI_ASSISTANT => $this->handleAiAssistant($conversation, $text),
                default => $this->restartFlow($conversation),
            };
        } catch (PricingException $exception) {
            $this->say($conversation, $exception->getMessage());
            $this->restartFlow($conversation);
        }

        return $conversation->refresh()->load('messages');
    }

    private function handleCategory(Conversation $conversation, string $text): void
    {
        if ($this->isHumanOption($text)) {
            $this->requestHuman($conversation);

            return;
        }

        if ($this->aiSupportEnabled() && $this->isOption($text, 'menu:ai')) {
            $this->enterAiAssistant($conversation);

            return;
        }

        if ($this->isLookupOption($text)) {
            $this->updateState($conversation, ['step' => self::STEP_LOOKUP]);
            $this->say(
                $conversation,
                'Escribe el código de tu solicitud (por ejemplo SOL-2026-ABC123) y te diré su estado.',
                [$this->option('menu:back', 'Volver al menú')],
                'lookup',
            );

            return;
        }

        $category = $this->matchCategory($text);

        if ($category === null) {
            $this->say(
                $conversation,
                'No encontré esa categoría. Elige una de las opciones.',
                $this->mainMenuOptions(),
                'menu',
            );

            return;
        }

        $services = Service::query()
            ->where('service_category_id', $category->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($services->isEmpty()) {
            $this->say(
                $conversation,
                'Todavía no hay servicios disponibles en esa categoría. Prueba con otra.',
                $this->mainMenuOptions(),
                'menu',
            );

            return;
        }

        $this->updateState($conversation, [
            'step' => self::STEP_SERVICE,
            'category_id' => $category->id,
            'service_id' => null,
        ]);

        $options = $services
            ->map(fn (Service $service): array => $this->option(
                'service:'.$service->id,
                $service->name,
            ))
            ->push($this->option('menu:back', 'Volver al menú'))
            ->all();

        $this->say(
            $conversation,
            "Categoría: {$category->name}.\n¿Qué servicio necesitas?",
            $options,
            'services',
        );
    }

    private function handleService(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text)) {
            $this->restartFlow($conversation);

            return;
        }

        $state = $this->state($conversation);
        $categoryId = is_numeric($state['category_id'] ?? null) ? (int) $state['category_id'] : null;
        $services = Service::query()
            ->where('service_category_id', $categoryId)
            ->where('is_active', true)
            ->with('prices')
            ->orderBy('name')
            ->get();

        $service = $this->matchService($text, $services);

        if ($service === null) {
            $options = $services
                ->map(fn (Service $item): array => $this->option('service:'.$item->id, $item->name))
                ->push($this->option('menu:back', 'Volver al menú'))
                ->all();

            $this->say($conversation, 'Elige un servicio de la lista.', $options, 'services');

            return;
        }

        $this->updateState($conversation, [
            'step' => self::STEP_SERVICE_DETAILS,
            'service_id' => $service->id,
        ]);

        $price = $service->currentPrice();
        $priceLine = $price !== null
            ? sprintf('Precio: %s %s', $this->money((float) $price->price), $this->currency())
            : 'Precio: consultar con un asesor';
        $duration = $service->estimated_duration_minutes !== null
            ? "Duración estimada: {$service->estimated_duration_minutes} minutos"
            : 'Duración: a confirmar';
        $included = is_string($service->included_work) && $service->included_work !== ''
            ? "\nIncluye: {$service->included_work}"
            : '';

        $this->say(
            $conversation,
            "{$service->name}\n{$service->description}{$included}\n{$duration}\n{$priceLine}",
            [
                $this->option('details:continue', 'Continuar'),
                $this->option('details:back', 'Elegir otro servicio'),
            ],
            'service_details',
        );
    }

    private function handleServiceDetails(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text) || $this->isOption($text, 'details:back')) {
            $this->updateState($conversation, ['step' => self::STEP_SERVICE]);
            $this->replayServices($conversation);

            return;
        }

        if (! $this->isOption($text, 'details:continue')) {
            $this->say($conversation, 'Pulsa Continuar para elegir cómo quieres el servicio.', [
                $this->option('details:continue', 'Continuar'),
                $this->option('details:back', 'Elegir otro servicio'),
            ]);

            return;
        }

        $this->updateState($conversation, ['step' => self::STEP_MODALITY]);
        $this->replayModalities($conversation);
    }

    private function handleModality(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text)) {
            $this->updateState($conversation, ['step' => self::STEP_SERVICE_DETAILS]);
            $this->replayServiceDetails($conversation);

            return;
        }

        $state = $this->state($conversation);
        $service = $this->currentService($state);
        $modalities = $service?->modalities
            ->where('is_active', true)
            ->sortBy('id')
            ->values() ?? collect();

        $modality = $this->matchModality($text, $modalities);

        if ($modality === null) {
            $this->replayModalities($conversation);

            return;
        }

        $this->updateState($conversation, [
            'step' => $modality->code === 'branch' ? self::STEP_QUOTE : self::STEP_ADDRESS,
            'modality_id' => $modality->id,
            'address_id' => null,
            'address_text' => null,
            'distance_km' => null,
        ]);

        if ($modality->code === 'branch') {
            $this->presentQuote($conversation);

            return;
        }

        $this->say(
            $conversation,
            "Escribe tu dirección (calle, número y zona).\nSi tu navegador lo permite, puedes usar el botón «Usar mi ubicación» para calcular el transporte con precisión.",
            [],
            'address',
        );
    }

    private function handleAddress(
        Conversation $conversation,
        string $text,
        ?float $latitude,
        ?float $longitude,
    ): void {
        $state = $this->state($conversation);
        $addressText = is_string($state['address_text'] ?? null) ? $state['address_text'] : null;

        if ($addressText === null) {
            $this->updateState($conversation, ['address_text' => $text]);

            if ($latitude !== null && $longitude !== null) {
                $this->storeAddress($conversation, $text, $latitude, $longitude);
                $this->presentQuote($conversation);

                return;
            }

            if ($this->mapsDriver() === 'simulator') {
                $this->storeAddress($conversation, $text, null, null);
                $this->presentQuote($conversation);

                return;
            }

            $this->say(
                $conversation,
                'Para calcular el transporte necesitamos tu ubicación. Pulsa «Usar mi ubicación» o escribe la latitud y longitud separadas por coma (ejemplo: -17.7833, -63.1821).',
                [],
                'address',
            );

            return;
        }

        $coordinates = $this->parseCoordinates($text, $latitude, $longitude);

        if ($coordinates !== null) {
            $this->storeAddress($conversation, $addressText, $coordinates[0], $coordinates[1]);
            $this->presentQuote($conversation);

            return;
        }

        if ($this->mapsDriver() === 'simulator' && in_array(mb_strtolower($text), ['omitir', 'no', 'no sé', 'no se'], true)) {
            $this->storeAddress($conversation, $addressText, null, null);
            $this->presentQuote($conversation);

            return;
        }

        $this->say(
            $conversation,
            'No pude leer las coordenadas. Escríbelas como latitud, longitud (ejemplo: -17.7833, -63.1821) o pulsa «Usar mi ubicación».',
            [],
            'address',
        );
    }

    private function handleQuote(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text) || $this->isOption($text, 'quote:back')) {
            $this->updateState($conversation, ['step' => self::STEP_MODALITY]);
            $this->replayModalities($conversation);

            return;
        }

        if (! $this->isOption($text, 'quote:continue')) {
            $this->say($conversation, '¿Deseas continuar con la solicitud?', [
                $this->option('quote:continue', 'Continuar'),
                $this->option('quote:back', 'Cambiar modalidad'),
            ], 'quote');

            return;
        }

        $this->advanceToCustomerData($conversation);
    }

    private function handleCustomerName(Conversation $conversation, string $text): void
    {
        if (mb_strlen($text) < 2) {
            $this->say($conversation, 'Escribe tu nombre completo, por favor.');

            return;
        }

        $this->updateCustomerState($conversation, ['name' => $text]);
        $this->updateState($conversation, ['step' => self::STEP_CUSTOMER_PHONE]);
        $this->say($conversation, '¿A qué número de teléfono podemos contactarte?');
    }

    private function handleCustomerPhone(Conversation $conversation, string $text): void
    {
        if (preg_match('/^[0-9+\s()-]{6,30}$/', $text) !== 1) {
            $this->say($conversation, 'Escribe un teléfono válido (mínimo 6 dígitos).');

            return;
        }

        $this->updateCustomerState($conversation, ['phone' => $text]);
        $this->updateState($conversation, ['step' => self::STEP_CUSTOMER_EMAIL]);
        $this->say(
            $conversation,
            "¿Tienes un correo electrónico? Escríbelo o responde «omitir».\nLo usaremos solo para enviarte la cotización.",
        );
    }

    private function handleCustomerEmail(Conversation $conversation, string $text): void
    {
        if (! in_array(mb_strtolower($text), ['omitir', 'no', 'ninguno'], true)
            && filter_var($text, FILTER_VALIDATE_EMAIL) === false) {
            $this->say($conversation, 'Escribe un correo válido o responde «omitir».');

            return;
        }

        if (! in_array(mb_strtolower($text), ['omitir', 'no', 'ninguno'], true)) {
            $this->updateCustomerState($conversation, ['email' => $text]);
        }

        $this->updateState($conversation, ['step' => self::STEP_CONFIRM]);
        $this->sayConfirmSummary($conversation);
    }

    private function handleConfirm(Conversation $conversation, string $text): void
    {
        if ($this->isOption($text, 'confirm:yes')) {
            $this->finalize($conversation);

            return;
        }

        if ($this->isOption($text, 'confirm:no')) {
            $this->restartFlow($conversation);
            $this->say(
                $conversation,
                'Entendido, no registramos la solicitud. Puedes empezar de nuevo cuando quieras.',
            );

            return;
        }

        $this->say($conversation, 'Confirma si deseas registrar la solicitud.', [
            $this->option('confirm:yes', 'Confirmar solicitud'),
            $this->option('confirm:no', 'Cancelar'),
        ], 'confirm');
    }

    private function handleCompleted(Conversation $conversation, string $text): void
    {
        if ($this->isHumanOption($text)) {
            $this->requestHuman($conversation);

            return;
        }

        if ($this->isLookupOption($text)) {
            $this->updateState($conversation, ['step' => self::STEP_LOOKUP]);
            $this->say(
                $conversation,
                'Escribe el código de tu solicitud y te diré su estado.',
                [$this->option('menu:back', 'Volver al menú')],
                'lookup',
            );

            return;
        }

        if ($this->aiSupportEnabled() && $this->isOption($text, 'menu:ai')) {
            $this->enterAiAssistant($conversation);

            return;
        }

        if ($this->isOption($text, 'menu:new') || $this->isBackOption($text)) {
            $this->restartFlow($conversation);

            return;
        }

        $this->say($conversation, '¿Qué deseas hacer ahora?', $this->completedOptions(), 'menu');
    }

    private function handleLookup(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text)) {
            $this->restartFlow($conversation);

            return;
        }

        $code = Str::upper(trim($text));
        $request = ServiceRequest::query()
            ->where('code', $code)
            ->where('customer_id', $conversation->customer_id)
            ->with(['modality', 'quotations'])
            ->first();

        if ($request === null) {
            $this->say(
                $conversation,
                "No encontré una solicitud con el código {$code}. Revisa el código y vuelve a intentarlo.",
                $this->lookupOptions(),
                'lookup',
            );

            return;
        }

        $quotation = $request->quotations->sortByDesc('id')->first();
        $lines = [
            "Solicitud {$request->code}",
            'Estado: '.$this->statusLabel($request->status),
            'Modalidad: '.$this->nameOrDash($request->modality),
        ];

        if ($quotation !== null) {
            $lines[] = sprintf(
                'Cotización %s: %s %s (%s)',
                $quotation->code,
                $this->money((float) $quotation->total),
                $quotation->currency,
                $quotation->status,
            );
        }

        $this->say($conversation, implode("\n", $lines), $this->lookupOptions(), 'lookup');
    }

    private function enterAiAssistant(Conversation $conversation): void
    {
        $this->updateState($conversation, [
            'step' => self::STEP_AI_ASSISTANT,
            'ai_services' => [],
        ]);

        $this->say(
            $conversation,
            "Modo asistente técnico activado. Escribe tu pregunta, por ejemplo: «¿Cómo configuro una impresora?».\nSolo respondo temas de soporte técnico.",
            [
                $this->option('menu:human', 'Hablar con un técnico'),
                $this->option('menu:back', 'Volver al menú'),
            ],
            'ai',
        );
    }

    /**
     * Answers technical questions without touching requests, quotations or
     * backend prices. Any other text is treated as a new question.
     */
    private function handleAiAssistant(Conversation $conversation, string $text): void
    {
        if ($this->isBackOption($text) || $this->isOption($text, 'ai:menu')) {
            $this->restartFlow($conversation);

            return;
        }

        if ($this->isHumanOption($text)) {
            $this->requestHuman($conversation);

            return;
        }

        if ($this->isOption($text, 'ai:services')) {
            $this->presentAiServices($conversation);

            return;
        }

        if ($this->isOption($text, 'ai:again')) {
            $this->say($conversation, 'Escribe tu consulta técnica.', [], 'ai');

            return;
        }

        $state = $this->state($conversation);
        $asked = is_numeric($state['ai_questions'] ?? null) ? (int) $state['ai_questions'] : 0;
        $limit = max(1, (int) config('support.ai_support.max_per_conversation', 10));

        if ($asked >= $limit) {
            $this->say(
                $conversation,
                'Alcanzaste el límite de consultas del asistente en esta conversación. Puedes hablar con un técnico o volver al menú.',
                $this->aiFollowUpOptions([]),
                'ai',
            );

            return;
        }

        $maxChars = max(1, (int) config('support.ai_support.max_question_chars', 500));

        if (mb_strlen(trim($text)) > $maxChars) {
            $this->say(
                $conversation,
                "Tu pregunta es muy larga. Resúmela en {$maxChars} caracteres o menos.",
                $this->aiFollowUpOptions([]),
                'ai',
            );

            return;
        }

        $question = $this->supportGuard->normalize($text);

        if ($question === '' || ! $this->supportGuard->isSupported($question)) {
            $this->say(
                $conversation,
                (string) config('support.ai_support.rejection_message'),
                $this->aiFollowUpOptions([]),
                'ai',
            );

            return;
        }

        $this->updateState($conversation, ['ai_questions' => $asked + 1]);

        $article = $this->supportKnowledge->forQuestion($question);
        $answer = $this->supportGuard->validate(
            $this->aiProvider->answer($question, $this->supportKnowledge->context($article)),
        );

        if ($answer === null) {
            $this->say(
                $conversation,
                "No pude completar la respuesta con el asistente. Mientras tanto, te dejo esta guía:\n{$this->supportKnowledge->curatedAnswer($article)}",
                $this->aiFollowUpOptions([]),
                'ai',
            );

            return;
        }

        $serviceIds = [];

        foreach ($this->supportGuard->activeServices($answer->serviceSlugs) as $service) {
            $serviceIds[] = (int) $service->id;
        }

        $this->updateState($conversation, ['ai_services' => $serviceIds]);

        $this->say($conversation, $answer->body, $this->aiFollowUpOptions($serviceIds), 'ai');
    }

    /** Hands the suggested services to the normal, backend-priced flow. */
    private function presentAiServices(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $ids = is_array($state['ai_services'] ?? null) ? $state['ai_services'] : [];
        $services = Service::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($services->isEmpty()) {
            $this->say(
                $conversation,
                'No tengo servicios relacionados para esta consulta.',
                $this->aiFollowUpOptions([]),
                'ai',
            );

            return;
        }

        $categoryId = (int) $services->first()->service_category_id;
        $services = $services
            ->filter(static fn (Service $service): bool => (int) $service->service_category_id === $categoryId)
            ->values();

        $this->updateState($conversation, [
            'step' => self::STEP_SERVICE,
            'category_id' => $categoryId,
            'service_id' => null,
            'ai_services' => [],
        ]);

        $options = $services
            ->map(fn (Service $service): array => $this->option('service:'.$service->id, $service->name))
            ->push($this->option('menu:back', 'Volver al menú'))
            ->all();

        $this->say($conversation, 'Estos servicios pueden ayudarte:', $options, 'services');
    }

    /**
     * @param  list<int>  $serviceIds
     * @return list<array{value: string, label: string}>
     */
    private function aiFollowUpOptions(array $serviceIds): array
    {
        $options = [$this->option('ai:again', 'Hacer otra pregunta')];

        if ($serviceIds !== []) {
            $options[] = $this->option('ai:services', 'Ver servicios relacionados');
        }

        $options[] = $this->option('menu:human', 'Hablar con un técnico');
        $options[] = $this->option('menu:back', 'Volver al menú');

        return $options;
    }

    private function aiSupportEnabled(): bool
    {
        return (bool) config('support.ai_support.enabled', true);
    }

    /** Builds the request, calculates the quote and asks for confirmation. */
    private function presentQuote(Conversation $conversation): void
    {
        $request = $this->ensureRequest($conversation);
        $state = $this->state($conversation);
        $calculation = $this->engine->calculate($this->inputFor($request, $state));

        $this->updateState($conversation, [
            'step' => self::STEP_QUOTE,
            'quote' => $this->quoteSnapshot($calculation),
        ]);

        $this->say(
            $conversation,
            $this->quoteText($calculation)."\n\n¿Deseas continuar con la solicitud?",
            [
                $this->option('quote:continue', 'Continuar'),
                $this->option('quote:back', 'Cambiar modalidad'),
            ],
            'quote',
        );
    }

    private function advanceToCustomerData(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $customer = is_array($state['customer'] ?? null) ? $state['customer'] : [];

        if (! is_string($customer['name'] ?? null) || trim((string) $customer['name']) === '') {
            $this->updateState($conversation, ['step' => self::STEP_CUSTOMER_NAME]);
            $this->say($conversation, '¿Cuál es tu nombre completo?');

            return;
        }

        if (! is_string($customer['phone'] ?? null) || trim((string) $customer['phone']) === '') {
            $this->updateState($conversation, ['step' => self::STEP_CUSTOMER_PHONE]);
            $this->say($conversation, '¿A qué número de teléfono podemos contactarte?');

            return;
        }

        if (! is_string($customer['email'] ?? null) || trim((string) $customer['email']) === '') {
            $this->updateState($conversation, ['step' => self::STEP_CUSTOMER_EMAIL]);
            $this->say(
                $conversation,
                "¿Tienes un correo electrónico? Escríbelo o responde «omitir».\nLo usaremos solo para enviarte la cotización.",
            );

            return;
        }

        $this->updateState($conversation, ['step' => self::STEP_CONFIRM]);
        $this->sayConfirmSummary($conversation);
    }

    private function sayConfirmSummary(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $customer = is_array($state['customer'] ?? null) ? $state['customer'] : [];
        $quote = is_array($state['quote'] ?? null) ? $state['quote'] : [];
        $service = $this->currentService($state);
        $modality = isset($state['modality_id']) && is_numeric($state['modality_id'])
            ? Modality::query()->find((int) $state['modality_id'])
            : null;

        $total = isset($quote['total']) && is_numeric($quote['total'])
            ? $this->money((float) $quote['total'])
            : '—';

        $lines = [
            'Revisa los datos de tu solicitud:',
            'Servicio: '.$this->nameOrDash($service),
            'Modalidad: '.$this->nameOrDash($modality),
            'Total estimado: '.$total.' '.$this->currency(),
            'Cliente: '.(string) ($customer['name'] ?? '—'),
            'Teléfono: '.(string) ($customer['phone'] ?? '—'),
        ];

        if (is_string($customer['email'] ?? null) && $customer['email'] !== '') {
            $lines[] = 'Correo: '.$customer['email'];
        }

        $this->say(
            $conversation,
            implode("\n", $lines),
            [
                $this->option('confirm:yes', 'Confirmar solicitud'),
                $this->option('confirm:no', 'Cancelar'),
            ],
            'confirm',
        );
    }

    private function finalize(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $requestId = is_numeric($state['request_id'] ?? null) ? (int) $state['request_id'] : null;
        $request = $requestId !== null ? ServiceRequest::query()->find($requestId) : null;

        if (! $request instanceof ServiceRequest) {
            throw new PricingException('No encontramos la solicitud en curso. Empecemos de nuevo.');
        }

        $customerData = is_array($state['customer'] ?? null) ? $state['customer'] : [];

        [$request, $quotation] = DB::transaction(function () use ($conversation, $request, $customerData): array {
            $customer = $conversation->customer()->firstOrFail();
            $customer->update([
                'name' => is_string($customerData['name'] ?? null) ? $customerData['name'] : $customer->name,
                'phone' => is_string($customerData['phone'] ?? null) ? $customerData['phone'] : $customer->phone,
                'email' => is_string($customerData['email'] ?? null) ? $customerData['email'] : $customer->email,
            ]);

            $state = $this->state($conversation);
            $calculation = $this->engine->calculate($this->inputFor($request, $state));
            $quotation = $this->createQuotation->handle(
                $request,
                $calculation,
                null,
                'Generada desde el chat web.',
            );

            $previousStatus = $request->status;
            $request->update(['status' => RequestStatus::QUOTED->value]);

            $request->statusHistory()->create([
                'from_status' => $previousStatus,
                'to_status' => RequestStatus::QUOTED->value,
                'changed_by' => null,
                'note' => 'Cotización generada por el chatbot.',
            ]);

            return [$request->refresh(), $quotation];
        });

        $this->updateState($conversation, [
            'step' => self::STEP_COMPLETED,
            'quotation_id' => $quotation->id,
        ]);

        $this->say(
            $conversation,
            sprintf(
                "¡Listo! Registramos tu solicitud %s.\nCotización %s por %s %s.\nUn asesor revisará el caso y te contactará por teléfono o correo.",
                $request->code,
                $quotation->code,
                $this->money((float) $quotation->total),
                $quotation->currency,
            ),
            $this->completedOptions(),
            'completed',
        );
    }

    /** Flags the conversation for a human agent and silences the bot. */
    public function requestHuman(Conversation $conversation): void
    {
        $conversation->update([
            'status' => ConversationStatus::HUMAN_REQUESTED->value,
            'priority' => 'high',
        ]);

        $this->updateState($conversation, ['step' => self::STEP_HUMAN]);

        $this->say(
            $conversation,
            'Listo, registramos tu solicitud de atención humana. Un asesor revisará la conversación.\nMientras la atención humana esté activa, el asistente no responderá automáticamente.',
        );

        $this->notifyStaff($conversation);
    }

    /** Hands the conversation back to the bot and restarts the guided flow. */
    public function resumeBot(Conversation $conversation): Conversation
    {
        $conversation->update([
            'status' => ConversationStatus::BOT->value,
            'assigned_to' => null,
            'closed_at' => null,
            'priority' => 'normal',
        ]);

        $this->restartFlow($conversation);

        return $conversation->refresh()->load('messages');
    }

    private function notifyStaff(Conversation $conversation): void
    {
        $permissions = Permission::query()
            ->whereIn('name', ['respond conversations', 'respond assigned conversations'])
            ->pluck('name')
            ->all();

        if ($permissions === []) {
            return;
        }

        $staff = User::query()
            ->where('is_active', true)
            ->permission($permissions)
            ->get();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new HumanSupportRequested($conversation));
        }
    }

    private function notifyAssignee(Conversation $conversation): void
    {
        if ($conversation->assigned_to === null) {
            return;
        }

        $assignee = User::query()->find($conversation->assigned_to);
        $lastMessage = $conversation->messages()->latest('id')->first();

        if ($assignee !== null && $lastMessage !== null) {
            $assignee->notify(new CustomerMessageReceived($conversation, $lastMessage));
        }
    }

    private function restartFlow(Conversation $conversation): void
    {
        $state = $this->state($conversation);

        $this->updateState($conversation, [
            'step' => self::STEP_CATEGORY,
            'category_id' => null,
            'service_id' => null,
            'modality_id' => null,
            'address_id' => null,
            'address_text' => null,
            'distance_km' => null,
            'request_id' => null,
            'quote' => null,
            'customer' => is_array($state['customer'] ?? null) ? $state['customer'] : [],
            'ai_questions' => is_numeric($state['ai_questions'] ?? null) ? (int) $state['ai_questions'] : 0,
            'ai_services' => [],
        ]);

        $this->say(
            $conversation,
            '¿Qué tipo de equipo necesitas atender?',
            $this->mainMenuOptions(),
            'menu',
        );
    }

    private function replayServices(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $categoryId = is_numeric($state['category_id'] ?? null) ? (int) $state['category_id'] : null;
        $services = Service::query()
            ->where('service_category_id', $categoryId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $options = $services
            ->map(fn (Service $service): array => $this->option('service:'.$service->id, $service->name))
            ->push($this->option('menu:back', 'Volver al menú'))
            ->all();

        $this->say($conversation, '¿Qué servicio necesitas?', $options, 'services');
    }

    private function replayServiceDetails(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $service = $this->currentService($state);

        if ($service === null) {
            $this->restartFlow($conversation);

            return;
        }

        $this->say($conversation, $service->name, [
            $this->option('details:continue', 'Continuar'),
            $this->option('details:back', 'Elegir otro servicio'),
        ], 'service_details');
    }

    private function replayModalities(Conversation $conversation): void
    {
        $state = $this->state($conversation);
        $service = $this->currentService($state);

        if ($service === null) {
            $this->restartFlow($conversation);

            return;
        }

        $options = $service->modalities
            ->where('is_active', true)
            ->sortBy('id')
            ->map(fn (Modality $modality): array => $this->option(
                'modality:'.$modality->id,
                $modality->name,
            ))
            ->push($this->option('menu:back', 'Volver al servicio'))
            ->values()
            ->all();

        $this->say(
            $conversation,
            '¿Cómo prefieres recibir el servicio?',
            $options,
            'modalities',
        );
    }

    /** Creates or updates the operational request for the current selections. */
    private function ensureRequest(Conversation $conversation): ServiceRequest
    {
        $state = $this->state($conversation);
        $customer = $conversation->customer()->firstOrFail();
        $channel = $conversation->channel()->firstOrFail();
        $modalityId = is_numeric($state['modality_id'] ?? null) ? (int) $state['modality_id'] : 0;
        $modality = Modality::query()->findOrFail($modalityId);
        $branch = Branch::query()->where('is_active', true)->orderBy('id')->first();
        $addressId = is_numeric($state['address_id'] ?? null) ? (int) $state['address_id'] : null;
        $address = $addressId !== null ? CustomerAddress::query()->find($addressId) : null;
        $distance = is_numeric($state['distance_km'] ?? null) ? (float) $state['distance_km'] : null;
        $serviceId = is_numeric($state['service_id'] ?? null) ? (int) $state['service_id'] : 0;
        $items = [['service_id' => $serviceId, 'quantity' => 1]];

        $requestId = is_numeric($state['request_id'] ?? null) ? (int) $state['request_id'] : null;
        $request = $requestId !== null ? ServiceRequest::query()->find($requestId) : null;

        if ($request instanceof ServiceRequest) {
            $request->update([
                'customer_id' => $customer->id,
                'branch_id' => $branch?->id,
                'channel_id' => $channel->id,
                'modality_id' => $modality->id,
                'customer_address_id' => $address?->id,
                'distance_km' => $distance,
            ]);

            $this->createRequest->syncItems($request, $items);

            return $request->refresh()->load('items');
        }

        $request = $this->createRequest->handle(
            $customer,
            $channel,
            $modality,
            $branch,
            $address,
            $distance,
            $items,
            'Solicitud creada desde el chat web.',
        );

        $this->updateState($conversation, ['request_id' => $request->id]);

        return $request;
    }

    private function storeAddress(
        Conversation $conversation,
        string $addressText,
        ?float $latitude,
        ?float $longitude,
    ): void {
        $customer = $conversation->customer()->firstOrFail();
        $address = CustomerAddress::query()->create([
            'customer_id' => $customer->id,
            'label' => 'Chat web',
            'address_line1' => $addressText,
            'city' => null,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'is_default' => $customer->addresses()->count() === 0,
        ]);

        $distance = null;

        if ($latitude === null || $longitude === null) {
            $distance = (float) config('support.integrations.maps.simulated_distance_km', 12);
        }

        $this->updateState($conversation, [
            'address_id' => $address->id,
            'address_text' => $addressText,
            'distance_km' => $distance,
        ]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function inputFor(ServiceRequest $request, array $state): QuotationCalculationInput
    {
        $serviceId = is_numeric($state['service_id'] ?? null) ? (int) $state['service_id'] : 0;

        return new QuotationCalculationInput(
            request: $request,
            services: [['service_id' => $serviceId, 'quantity' => 1]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function quoteSnapshot(QuotationCalculation $calculation): array
    {
        return [
            'subtotal' => $calculation->subtotal,
            'discount_total' => $calculation->discountTotal,
            'transport_total' => $calculation->transportTotal,
            'home_visit_total' => $calculation->homeVisitTotal,
            'tax_total' => $calculation->taxTotal,
            'total' => $calculation->total,
            'currency' => (string) config('support.currency'),
            'items' => array_map(
                static fn (array $item): string => sprintf(
                    '%s: %s',
                    (string) $item['description'],
                    number_format((float) $item['total'], 2, '.', ','),
                ),
                $calculation->items,
            ),
        ];
    }

    private function quoteText(QuotationCalculation $calculation): string
    {
        $currency = (string) config('support.currency');
        $lines = ['Resumen de tu cotización:'];

        foreach ($calculation->items as $item) {
            $lines[] = sprintf(
                '• %s: %s %s',
                (string) $item['description'],
                $this->money((float) $item['total']),
                $currency,
            );
        }

        $lines[] = sprintf('Subtotal: %s %s', $this->money($calculation->subtotal), $currency);

        if ($calculation->discountTotal > 0) {
            $lines[] = sprintf('Descuentos: -%s %s', $this->money($calculation->discountTotal), $currency);
        }

        if ($calculation->transportTotal > 0) {
            $lines[] = sprintf('Transporte: %s %s', $this->money($calculation->transportTotal), $currency);
        }

        if ($calculation->homeVisitTotal > 0) {
            $lines[] = sprintf('Visita a domicilio: %s %s', $this->money($calculation->homeVisitTotal), $currency);
        }

        if ($calculation->taxTotal > 0) {
            $lines[] = sprintf('Impuestos: %s %s', $this->money($calculation->taxTotal), $currency);
        }

        $lines[] = sprintf('Total: %s %s', $this->money($calculation->total), $currency);

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, array{value: string, label: string}>  $options
     */
    private function say(
        Conversation $conversation,
        string $body,
        array $options = [],
        string $kind = 'text',
    ): Message {
        $message = $conversation->messages()->create([
            'sender_type' => 'bot',
            'sender_id' => null,
            'body' => $body,
            'metadata' => [
                'kind' => $kind,
                'options' => $options,
            ],
            'is_read' => false,
            'sent_at' => Date::now(),
        ]);

        $conversation->update(['last_message_at' => Date::now()]);

        $this->outbound->send($conversation, $this->outboundBody($body, $options));

        return $message;
    }

    /**
     * Text-only providers have no quick-reply buttons, so the labels are
     * appended as a numbered list and inbound numeric replies are mapped back
     * to their option values by {@see InboundMessageProcessor}.
     *
     * @param  array<int, array{value: string, label: string}>  $options
     */
    private function outboundBody(string $body, array $options): string
    {
        if ($options === []) {
            return $body;
        }

        $lines = [];

        foreach ($options as $index => $option) {
            $lines[] = ($index + 1).'. '.$option['label'];
        }

        return $body."\n\n".implode("\n", $lines);
    }

    private function recordInbound(
        Conversation $conversation,
        string $text,
        ?string $externalMessageId = null,
    ): void {
        $conversation->messages()->create([
            'sender_type' => 'customer',
            'sender_id' => $conversation->customer?->user_id,
            'body' => $text,
            'external_id' => $externalMessageId,
            'is_read' => false,
            'sent_at' => Date::now(),
        ]);

        $conversation->update(['last_message_at' => Date::now()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Conversation $conversation): array
    {
        $state = $conversation->getAttribute('bot_state');

        if (is_string($state)) {
            $state = json_decode($state, true);
        }

        return is_array($state) ? $state : [];
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function updateState(Conversation $conversation, array $patch): void
    {
        $conversation->update([
            'bot_state' => array_merge($this->state($conversation), $patch),
        ]);
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function updateCustomerState(Conversation $conversation, array $patch): void
    {
        $state = $this->state($conversation);
        $customer = is_array($state['customer'] ?? null) ? $state['customer'] : [];

        $this->updateState($conversation, [
            'customer' => array_merge($customer, $patch),
        ]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function currentService(array $state): ?Service
    {
        $serviceId = is_numeric($state['service_id'] ?? null) ? (int) $state['service_id'] : null;

        if ($serviceId === null) {
            return null;
        }

        return Service::query()
            ->with(['prices', 'modalities'])
            ->find($serviceId);
    }

    private function resolveCustomer(?User $user): Customer
    {
        if ($user !== null) {
            $customer = Customer::query()->where('user_id', $user->id)->first();

            if ($customer instanceof Customer) {
                return $customer;
            }

            return Customer::query()->create([
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
            ]);
        }

        return Customer::query()->create([
            'name' => 'Cliente web',
            'email' => null,
            'phone' => null,
        ]);
    }

    private function matchCategory(string $text): ?ServiceCategory
    {
        $id = $this->extractId($text, 'category');

        if ($id !== null) {
            return ServiceCategory::query()
                ->where('id', $id)
                ->where('is_active', true)
                ->first();
        }

        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $this->matchByLabel($text, $categories);
    }

    /**
     * @param  Collection<int, Service>  $services
     */
    private function matchService(string $text, $services): ?Service
    {
        $id = $this->extractId($text, 'service');

        if ($id !== null) {
            return $services->firstWhere('id', $id);
        }

        return $this->matchByLabel($text, $services);
    }

    /**
     * @param  Collection<int, Modality>  $modalities
     */
    private function matchModality(string $text, $modalities): ?Modality
    {
        $id = $this->extractId($text, 'modality');

        if ($id !== null) {
            return $modalities->firstWhere('id', $id);
        }

        return $this->matchByLabel($text, $modalities);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Collection<int, TModel>  $items
     * @return TModel|null
     */
    private function matchByLabel(string $text, $items)
    {
        $normalized = mb_strtolower(trim($text));
        $index = ctype_digit($normalized) ? (int) $normalized : null;

        if ($index !== null && $index >= 1 && $index <= $items->count()) {
            return $items->values()->get($index - 1);
        }

        return $items->first(
            static fn ($item): bool => mb_strtolower((string) $item->getAttribute('name')) === $normalized,
        );
    }

    /** Reads the display name without assuming the concrete model type. */
    private function nameOrDash(?Model $model): string
    {
        return $model === null ? '—' : (string) $model->getAttribute('name');
    }

    private function extractId(string $text, string $prefix): ?int
    {
        if (preg_match('/^'.preg_quote($prefix, '/').':(\d+)$/', trim($text), $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function mainMenuOptions(): array
    {
        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (ServiceCategory $category): array => $this->option(
                'category:'.$category->id,
                $category->name,
            ))
            ->all();

        $aiOption = $this->aiSupportEnabled()
            ? [$this->option('menu:ai', 'Tengo una pregunta técnica (IA)')]
            : [];

        return [
            ...$categories,
            ...$aiOption,
            $this->option('menu:lookup', 'Consultar estado de mi solicitud'),
            $this->option('menu:human', 'Quiero hablar con un técnico'),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function completedOptions(): array
    {
        $aiOption = $this->aiSupportEnabled()
            ? [$this->option('menu:ai', 'Tengo una pregunta técnica (IA)')]
            : [];

        return [
            $this->option('menu:new', 'Nueva solicitud'),
            ...$aiOption,
            $this->option('menu:lookup', 'Consultar estado'),
            $this->option('menu:human', 'Hablar con un técnico'),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function lookupOptions(): array
    {
        return [
            $this->option('menu:back', 'Volver al menú'),
            $this->option('menu:human', 'Hablar con un técnico'),
        ];
    }

    /**
     * @return array{value: string, label: string}
     */
    private function option(string $value, string $label): array
    {
        return ['value' => $value, 'label' => $label];
    }

    private function isOption(string $text, string $value): bool
    {
        return trim($text) === $value;
    }

    private function isBackOption(string $text): bool
    {
        return in_array(mb_strtolower(trim($text)), ['menu:back', 'volver', 'atrás', 'atras'], true);
    }

    private function isLookupOption(string $text): bool
    {
        return in_array(mb_strtolower(trim($text)), ['menu:lookup', 'consultar estado', 'estado'], true);
    }

    private function isHumanOption(string $text): bool
    {
        return in_array(mb_strtolower(trim($text)), ['menu:human', 'quiero hablar con un técnico', 'hablar con un técnico'], true);
    }

    /**
     * @return array{0: float, 1: float}|null
     */
    private function parseCoordinates(string $text, ?float $latitude, ?float $longitude): ?array
    {
        if ($latitude !== null && $longitude !== null
            && abs($latitude) <= 90 && abs($longitude) <= 180) {
            return [$latitude, $longitude];
        }

        if (preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/', $text, $matches) !== 1) {
            return null;
        }

        $lat = (float) $matches[1];
        $lng = (float) $matches[2];

        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return [$lat, $lng];
    }

    private function mapsDriver(): string
    {
        return (string) config('support.integrations.maps.driver', 'simulator');
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            RequestStatus::PENDING_REVIEW->value => 'Pendiente de revisión',
            RequestStatus::NEEDS_INFORMATION->value => 'Requiere información',
            RequestStatus::QUOTED->value => 'Cotizada',
            RequestStatus::AWAITING_CUSTOMER->value => 'Esperando tu respuesta',
            RequestStatus::CONFIRMED->value => 'Confirmada',
            RequestStatus::SCHEDULED->value => 'Programada',
            RequestStatus::IN_PROGRESS->value => 'En progreso',
            RequestStatus::AWAITING_APPROVAL->value => 'Esperando aprobación',
            RequestStatus::COMPLETED->value => 'Completada',
            RequestStatus::DELIVERED->value => 'Entregada',
            RequestStatus::CANCELLED->value => 'Cancelada',
            default => $status,
        };
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', ',');
    }

    private function currency(): string
    {
        return (string) config('support.currency');
    }
}
