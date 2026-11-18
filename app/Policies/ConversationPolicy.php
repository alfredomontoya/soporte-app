<?php

namespace App\Policies;

use App\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;

/** Enforces the chatbot-to-human handover rules. */
class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view conversations')
            || $user->can('respond assigned conversations')
            || $user->can('chat with bot');
    }

    public function view(User $user, Conversation $conversation): bool
    {
        if ($user->can('view conversations')) {
            return true;
        }

        if ($user->can('respond assigned conversations') && $conversation->assigned_to === $user->id) {
            return true;
        }

        if ($user->can('respond assigned conversations')
            && $conversation->assigned_to === null
            && $conversation->status === ConversationStatus::HUMAN_REQUESTED->value) {
            return true;
        }

        return $user->can('chat with bot')
            && $conversation->customer()
                ->where('user_id', $user->id)
                ->exists();
    }

    public function respond(User $user, Conversation $conversation): bool
    {
        if ($conversation->status === ConversationStatus::CLOSED->value) {
            return false;
        }

        if ($user->can('respond conversations')) {
            return true;
        }

        if ($user->can('respond assigned conversations') && $conversation->assigned_to === $user->id) {
            return true;
        }

        return $user->can('chat with bot')
            && $conversation->customer()
                ->where('user_id', $user->id)
                ->exists();
    }

    /** Claims a waiting conversation. Technicians may only claim unassigned or their own. */
    public function accept(User $user, Conversation $conversation): bool
    {
        if (! in_array($conversation->status, [
            ConversationStatus::HUMAN_REQUESTED->value,
            ConversationStatus::ASSIGNED->value,
            ConversationStatus::IN_PROGRESS->value,
        ], true)) {
            return false;
        }

        if ($user->can('respond conversations')) {
            return true;
        }

        return $user->can('respond assigned conversations')
            && ($conversation->assigned_to === null || $conversation->assigned_to === $user->id);
    }

    /** Ends the human support session permanently. */
    public function close(User $user, Conversation $conversation): bool
    {
        if ($conversation->status === ConversationStatus::CLOSED->value) {
            return false;
        }

        return $this->isStaffResponder($user, $conversation);
    }

    /** Gives the conversation back to the chatbot without closing it. */
    public function returnToBot(User $user, Conversation $conversation): bool
    {
        if (in_array($conversation->status, [
            ConversationStatus::BOT->value,
            ConversationStatus::CLOSED->value,
        ], true)) {
            return false;
        }

        return $this->isStaffResponder($user, $conversation);
    }

    public function assign(User $user, Conversation $conversation): bool
    {
        return $user->can('assign technicians')
            && $conversation->status !== ConversationStatus::CLOSED->value;
    }

    public function update(User $user, Conversation $conversation): bool
    {
        return $user->can('respond conversations');
    }

    public function delete(User $user, Conversation $conversation): bool
    {
        return false;
    }

    private function isStaffResponder(User $user, Conversation $conversation): bool
    {
        if ($user->can('respond conversations')) {
            return true;
        }

        return $user->can('respond assigned conversations')
            && $conversation->assigned_to === $user->id;
    }
}
