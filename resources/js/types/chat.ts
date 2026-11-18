export type ChatOption = {
    value: string;
    label: string;
};

export type ChatMessage = {
    id: number;
    sender: string;
    body: string;
    kind: string;
    options: ChatOption[];
    sent_at: string | null;
};

export type ChatConversation = {
    token: string;
    status: string;
    is_bot_active: boolean;
    step: string | null;
    request_code: string | null;
    messages: ChatMessage[];
};
