import type { Paginated } from './admin';

export type ConversationStatus =
    | 'bot'
    | 'human_requested'
    | 'assigned'
    | 'in_progress'
    | 'closed';

export type ConversationPriority = 'low' | 'normal' | 'high' | 'urgent';

export type InboxMessage = {
    id: number;
    sender_type: 'customer' | 'agent' | 'bot' | 'system';
    sender_id: number | null;
    sender_name: string | null;
    body: string;
    kind: string;
    options: { value: string; label: string }[];
    is_read: boolean;
    sent_at: string | null;
};

export type InboxConversation = {
    id: number;
    status: ConversationStatus;
    priority: ConversationPriority;
    assigned_to: number | null;
    assignee: { id: number; name: string } | null;
    customer: {
        id: number | null;
        user_id: number | null;
        name: string | null;
        phone: string | null;
        email: string | null;
    };
    channel: {
        id: number | null;
        code: string | null;
        name: string | null;
    };
    last_message_at: string | null;
    closed_at: string | null;
    created_at: string;
    unread_count: number;
    waiting_minutes: number | null;
    last_message: InboxMessage | null;
    messages: InboxMessage[];
};

export type InboxSummary = {
    pending: number;
    mine: number;
    unread: number;
};

export type InboxListResponse = Paginated<InboxConversation> & {
    summary: InboxSummary;
};

export type AgentOption = {
    id: number;
    name: string;
    email: string;
};

export type QuickResponseRecord = {
    id: number;
    title: string;
    body: string;
    sort_order: number;
    is_active: boolean;
    created_at: string;
};

export type AppNotification = {
    id: string;
    type: string;
    title: string;
    body: string;
    conversation_id: number | null;
    url: string | null;
    level: string;
    read_at: string | null;
    created_at: string;
};

export type NotificationListResponse = Paginated<AppNotification> & {
    unread_count: number;
};

export const conversationStatusLabels: Record<ConversationStatus, string> = {
    bot: 'Bot',
    human_requested: 'Esperando asesor',
    assigned: 'Asignada',
    in_progress: 'En atención',
    closed: 'Cerrada',
};

export const conversationStatusBadgeVariant: Record<
    ConversationStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    bot: 'outline',
    human_requested: 'destructive',
    assigned: 'default',
    in_progress: 'default',
    closed: 'secondary',
};

export const conversationPriorityLabels: Record<ConversationPriority, string> =
    {
        low: 'Baja',
        normal: 'Normal',
        high: 'Alta',
        urgent: 'Urgente',
    };
