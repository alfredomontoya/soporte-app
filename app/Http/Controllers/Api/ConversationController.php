<?php

namespace App\Http\Controllers\Api;

use App\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\AssignConversationRequest;
use App\Http\Requests\Inbox\StoreConversationMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use App\Models\User;
use App\Notifications\ConversationAssigned;
use App\Services\Chatbot\ChatbotEngine;
use App\Services\Messaging\OutboundMessenger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Human support inbox: claim, assign, reply, return to the bot and close. */
class ConversationController extends Controller
{
    private const RELATIONS = ['customer', 'channel', 'assignee', 'lastMessage.sender'];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $user = $request->user();
        $status = trim((string) $request->input('status'));
        $scope = trim((string) $request->input('scope'));
        $priority = trim((string) $request->input('priority'));
        $search = trim((string) $request->input('search'));

        $conversations = Conversation::query()
            ->with(self::RELATIONS)
            ->withCount(['messages as unread_count' => function (Builder $query): void {
                $query->where('sender_type', 'customer')->where('is_read', false);
            }])
            ->when(! $user?->can('view conversations'), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('assigned_to', $user?->id)
                        ->orWhere(function (Builder $query): void {
                            $query->whereNull('assigned_to')
                                ->where('status', ConversationStatus::HUMAN_REQUESTED->value);
                        });
                });
            })
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($priority !== '', fn (Builder $query) => $query->where('priority', $priority))
            ->when($scope === 'mine', fn (Builder $query) => $query->where('assigned_to', $user?->id))
            ->when($scope === 'pending', function (Builder $query): void {
                $query->where('status', ConversationStatus::HUMAN_REQUESTED->value)
                    ->whereNull('assigned_to');
            })
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereHas('customer', function (Builder $query) use ($search): void {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })->orWhere('id', 'like', "%{$search}%");
                });
            })
            ->orderByRaw(
                'CASE status WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 2 ELSE 3 END',
                [
                    ConversationStatus::HUMAN_REQUESTED->value,
                    ConversationStatus::ASSIGNED->value,
                    ConversationStatus::IN_PROGRESS->value,
                ],
            )
            ->orderByDesc('last_message_at')
            ->paginate(25)
            ->withQueryString();

        return ConversationResource::collection($conversations)
            ->additional(['summary' => $this->summary($request)])
            ->response();
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    /** A technician claims a waiting conversation, or an administrator takes it over. */
    public function accept(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('accept', $conversation);

        $user = $request->user();

        DB::transaction(function () use ($conversation, $user): void {
            $this->releaseAssignments($conversation);

            $conversation->update([
                'assigned_to' => $user?->id,
                'status' => ConversationStatus::ASSIGNED->value,
                'closed_at' => null,
            ]);

            $conversation->assignments()->create([
                'user_id' => $user?->id,
                'assigned_by' => $user?->id,
                'assigned_at' => now(),
            ]);
        });

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    public function assign(AssignConversationRequest $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('assign', $conversation);

        $target = User::query()->findOrFail((int) $request->validated('user_id'));

        if (! $target->can('respond conversations') && ! $target->can('respond assigned conversations')) {
            throw ValidationException::withMessages([
                'user_id' => 'El usuario seleccionado no puede atender conversaciones.',
            ]);
        }

        DB::transaction(function () use ($conversation, $request, $target): void {
            $this->releaseAssignments($conversation);

            $conversation->update([
                'assigned_to' => $target->id,
                'status' => ConversationStatus::ASSIGNED->value,
                'closed_at' => null,
            ]);

            $conversation->assignments()->create([
                'user_id' => $target->id,
                'assigned_by' => $request->user()?->id,
                'assigned_at' => now(),
            ]);
        });

        $target->notify(new ConversationAssigned($conversation->load('customer'), $request->user()));

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    /** Ends the human session and lets the chatbot answer again. */
    public function returnToBot(
        Request $request,
        Conversation $conversation,
        ChatbotEngine $engine,
    ): JsonResponse {
        $this->authorize('returnToBot', $conversation);

        DB::transaction(function () use ($conversation, $engine): void {
            $this->releaseAssignments($conversation);
            $engine->resumeBot($conversation);
        });

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    public function close(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('close', $conversation);

        DB::transaction(function () use ($conversation): void {
            $this->releaseAssignments($conversation);

            $conversation->update([
                'status' => ConversationStatus::CLOSED->value,
                'closed_at' => now(),
            ]);
        });

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    /** Agent reply from the inbox. Replying also claims the conversation. */
    public function message(
        StoreConversationMessageRequest $request,
        Conversation $conversation,
        OutboundMessenger $outbound,
    ): JsonResponse {
        $this->authorize('respond', $conversation);

        $user = $request->user();
        $body = trim((string) $request->validated('message'));

        DB::transaction(function () use ($conversation, $user, $body): void {
            if ($conversation->assigned_to === null) {
                $this->releaseAssignments($conversation);

                $conversation->assignments()->create([
                    'user_id' => $user?->id,
                    'assigned_by' => $user?->id,
                    'assigned_at' => now(),
                ]);
            }

            $conversation->update([
                'assigned_to' => $conversation->assigned_to ?? $user?->id,
                'status' => ConversationStatus::IN_PROGRESS->value,
                'closed_at' => null,
            ]);

            $conversation->messages()
                ->where('sender_type', 'customer')
                ->where('is_read', false)
                ->update(['is_read' => true]);

            $conversation->messages()->create([
                'sender_type' => 'agent',
                'sender_id' => $user?->id,
                'body' => $body,
                'is_read' => true,
                'sent_at' => now(),
            ]);

            $conversation->update(['last_message_at' => now()]);
        });

        $outbound->send($conversation->loadMissing('channel'), $body);

        return (new ConversationResource($this->loadConversation($conversation)))->response();
    }

    /** Marks every customer message as read when the agent opens the thread. */
    public function markRead(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('view', $conversation);

        $updated = $conversation->messages()
            ->where('sender_type', 'customer')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json(['updated' => $updated]);
    }

    /** Active staff that can receive a conversation from the assign dialog. */
    public function agents(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Conversation::class);

        $agents = User::query()
            ->where('is_active', true)
            ->permission(['respond conversations', 'respond assigned conversations'])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json([
            'data' => $agents->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])->values()->all(),
        ]);
    }

    /** @return array{pending: int, mine: int, unread: int} */
    private function summary(Request $request): array
    {
        $user = $request->user();

        $base = Conversation::query()
            ->where('status', '!=', ConversationStatus::CLOSED->value)
            ->when(! $user?->can('view conversations'), function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('assigned_to', $user?->id)
                        ->orWhere(function (Builder $query): void {
                            $query->whereNull('assigned_to')
                                ->where('status', ConversationStatus::HUMAN_REQUESTED->value);
                        });
                });
            });

        $counts = (clone $base)
            ->selectRaw(
                'COALESCE(SUM(status = ? AND assigned_to IS NULL), 0) AS pending, '
                .'COALESCE(SUM(assigned_to = ? AND status IN (?, ?)), 0) AS mine, '
                .'COALESCE(SUM(EXISTS ('
                .'SELECT 1 FROM messages m WHERE m.conversation_id = conversations.id '
                .'AND m.sender_type = ? AND m.is_read = 0)), 0) AS unread',
                [
                    ConversationStatus::HUMAN_REQUESTED->value,
                    $user?->id,
                    ConversationStatus::ASSIGNED->value,
                    ConversationStatus::IN_PROGRESS->value,
                    'customer',
                ],
            )
            ->first();

        return [
            'pending' => (int) $counts?->getAttribute('pending'),
            'mine' => (int) $counts?->getAttribute('mine'),
            'unread' => (int) $counts?->getAttribute('unread'),
        ];
    }

    private function loadConversation(Conversation $conversation): Conversation
    {
        $conversation = $conversation->fresh([
            'customer',
            'channel',
            'assignee',
            'lastMessage.sender',
            'messages.sender',
        ]) ?? $conversation;

        return $conversation->loadCount(['messages as unread_count' => function (Builder $query): void {
            $query->where('sender_type', 'customer')->where('is_read', false);
        }]);
    }

    private function releaseAssignments(Conversation $conversation): void
    {
        $conversation->assignments()
            ->whereNull('released_at')
            ->update(['released_at' => now()]);
    }
}
