<?php

namespace App\Http\Controllers\Api;

use App\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chatbot\StoreChatMessageRequest;
use App\Http\Resources\ChatConversationResource;
use App\Models\Conversation;
use App\Services\Chatbot\ChatbotEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public web chat. Guests resume their conversation with the opaque token
 * returned by `start`; authenticated users are linked to their customer record.
 */
class ChatbotController extends Controller
{
    public function page(): Response
    {
        return Inertia::render('chat/index');
    }

    public function start(Request $request, ChatbotEngine $engine): JsonResponse
    {
        $conversation = $engine->start($request->user());

        return (new ChatConversationResource($conversation->load('messages')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Conversation $conversation): ChatConversationResource
    {
        return new ChatConversationResource($conversation->load('messages'));
    }

    public function message(
        StoreChatMessageRequest $request,
        Conversation $conversation,
        ChatbotEngine $engine,
    ): ChatConversationResource {
        $engine->handle(
            $conversation,
            (string) $request->string('message'),
            $request->has('latitude') ? (float) $request->input('latitude') : null,
            $request->has('longitude') ? (float) $request->input('longitude') : null,
        );

        return new ChatConversationResource($conversation->refresh()->load('messages'));
    }

    public function human(Conversation $conversation, ChatbotEngine $engine): ChatConversationResource
    {
        if ($conversation->status === ConversationStatus::BOT->value) {
            $engine->requestHuman($conversation);
        }

        return new ChatConversationResource($conversation->refresh()->load('messages'));
    }
}
