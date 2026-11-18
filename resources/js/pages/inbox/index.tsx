import { Head, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowLeft,
    Bot,
    CheckCircle2,
    Clock,
    Headset,
    MessageSquare,
    RefreshCw,
    Search,
    Send,
    Undo2,
    UserRound,
    UserRoundCheck,
    XCircle,
    Zap,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    accept as acceptConversation,
    agents as agentsApi,
    assign as assignConversation,
    close as closeConversation,
    index as conversationsApi,
    markRead as markConversationRead,
    message as sendConversationMessage,
    returnToBot as returnToBotConversation,
    show as showConversation,
} from '@/actions/App/Http/Controllers/Api/ConversationController';
import {
    destroy as destroyQuickResponse,
    index as quickResponsesApi,
    store as storeQuickResponse,
} from '@/actions/App/Http/Controllers/Api/QuickResponseController';
import { ConfirmDialog } from '@/components/admin/confirm-dialog';
import { DataPagination } from '@/components/admin/data-pagination';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { useApiList, useApiResource } from '@/hooks/use-api-list';
import { formatDateTime, formatTime } from '@/lib/format';
import { jsonRequest } from '@/lib/http';
import { cn } from '@/lib/utils';
import { index as inboxPage } from '@/routes/inbox';
import type {
    AgentOption,
    InboxConversation,
    InboxListResponse,
    InboxMessage,
    QuickResponseRecord,
} from '@/types';
import {
    conversationPriorityLabels,
    conversationStatusBadgeVariant,
    conversationStatusLabels,
} from '@/types/inbox';

const POLL_INTERVAL = 15_000;

function selectedFromUrl(): number | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const value = new URLSearchParams(window.location.search).get(
        'conversation',
    );
    const id = Number(value);

    return Number.isInteger(id) && id > 0 ? id : null;
}

function waitingLabel(minutes: number): string {
    if (minutes < 60) {
        return `${minutes} min sin respuesta`;
    }

    const hours = Math.floor(minutes / 60);

    return `${hours} h sin respuesta`;
}

function senderLabel(message: InboxMessage | null): string {
    if (message === null) {
        return 'Sin mensajes';
    }

    if (message.sender_type === 'customer') {
        return 'Cliente';
    }

    if (message.sender_type === 'bot') {
        return 'Bot';
    }

    return message.sender_name ?? 'Asesor';
}

export default function InboxIndex() {
    const { auth } = usePage().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [status, setStatus] = useState('all');
    const [scope, setScope] = useState('all');
    const [page, setPage] = useState(1);

    const [selectedId, setSelectedId] = useState<number | null>(
        selectedFromUrl,
    );
    const [thread, setThread] = useState<InboxConversation | null>(null);
    const [threadLoading, setThreadLoading] = useState(
        selectedFromUrl() !== null,
    );
    const [threadError, setThreadError] = useState<string | null>(null);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);
    const [actionProcessing, setActionProcessing] = useState(false);

    const [assignOpen, setAssignOpen] = useState(false);
    const [agentId, setAgentId] = useState('');
    const [confirmAction, setConfirmAction] = useState<
        'return' | 'close' | null
    >(null);
    const [quickOpen, setQuickOpen] = useState(false);
    const [quickManagerOpen, setQuickManagerOpen] = useState(false);
    const [quickForm, setQuickForm] = useState({ title: '', body: '' });
    const [savingQuick, setSavingQuick] = useState(false);

    const bottomRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const list = useApiList<InboxConversation>(conversationsApi.url(), {
        search: searchTerm,
        status: status === 'all' ? undefined : status,
        scope: scope === 'all' ? undefined : scope,
        page,
    });

    const summary = (list.data as InboxListResponse | null)?.summary ?? {
        pending: 0,
        mine: 0,
        unread: 0,
    };

    const agents = useApiResource<{ data: AgentOption[] }>(agentsApi.url());
    const quickResponses = useApiResource<QuickResponseRecord[]>(
        quickResponsesApi.url({ query: { active_only: 1 } }),
    );

    const reloadList = list.reload;

    const loadThread = useCallback(
        async (id: number, silent = false) => {
            if (!silent) {
                setThreadLoading(true);
            }

            try {
                const data = await jsonRequest<InboxConversation>(
                    showConversation.url(id),
                );

                setThread(data);
                setThreadError(null);

                if (data.unread_count > 0) {
                    await jsonRequest(markConversationRead.url(id), {
                        method: 'POST',
                    });

                    setThread((current) =>
                        current === null || current.id !== id
                            ? current
                            : {
                                  ...current,
                                  unread_count: 0,
                                  messages: current.messages.map((message) =>
                                      message.sender_type === 'customer'
                                          ? { ...message, is_read: true }
                                          : message,
                                  ),
                              },
                    );
                    reloadList();
                }
            } catch {
                if (!silent) {
                    setThreadError(
                        'No se pudo cargar la conversación. Inténtalo de nuevo.',
                    );
                }
            } finally {
                if (!silent) {
                    setThreadLoading(false);
                }
            }
        },
        [reloadList],
    );

    useEffect(() => {
        if (selectedId === null) {
            setThread(null);
            setThreadError(null);

            return;
        }

        setDraft('');
        void loadThread(selectedId);
    }, [selectedId, loadThread]);

    useEffect(() => {
        const timer = window.setInterval(() => reloadList(), POLL_INTERVAL);

        return () => window.clearInterval(timer);
    }, [reloadList]);

    useEffect(() => {
        if (selectedId === null) {
            return;
        }

        const timer = window.setInterval(
            () => void loadThread(selectedId, true),
            POLL_INTERVAL,
        );

        return () => window.clearInterval(timer);
    }, [selectedId, loadThread]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({
            behavior: 'smooth',
            block: 'end',
        });
    }, [thread?.messages.length, selectedId]);

    const selectConversation = (id: number) => {
        setSelectedId(id);
        window.history.replaceState(
            null,
            '',
            inboxPage.url({ query: { conversation: id } }),
        );
    };

    const clearSelection = () => {
        setSelectedId(null);
        setThread(null);
        window.history.replaceState(null, '', inboxPage.url());
    };

    const runAction = async (
        url: string,
        successMessage: string,
        body?: unknown,
    ): Promise<InboxConversation | null> => {
        setActionProcessing(true);

        try {
            const updated = await jsonRequest<InboxConversation>(url, {
                method: 'POST',
                body,
            });

            setThread(updated);
            reloadList();
            toast.success(successMessage);

            return updated;
        } catch {
            toast.error('No se pudo completar la acción.');

            return null;
        } finally {
            setActionProcessing(false);
        }
    };

    const accept = async () => {
        if (selectedId === null) {
            return;
        }

        await runAction(
            acceptConversation.url(selectedId),
            'Conversación tomada.',
        );
    };

    const assign = async () => {
        if (selectedId === null || agentId === '') {
            return;
        }

        const updated = await runAction(
            assignConversation.url(selectedId),
            'Conversación asignada.',
            { user_id: Number(agentId) },
        );

        if (updated !== null) {
            setAssignOpen(false);
            setAgentId('');
        }
    };

    const confirmThreadAction = async () => {
        if (selectedId === null || confirmAction === null) {
            return;
        }

        const updated = await runAction(
            confirmAction === 'return'
                ? returnToBotConversation.url(selectedId)
                : closeConversation.url(selectedId),
            confirmAction === 'return'
                ? 'La conversación volvió al bot.'
                : 'Conversación cerrada.',
        );

        if (updated !== null) {
            setConfirmAction(null);
        }
    };

    const send = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const text = draft.trim();

        if (selectedId === null || text === '' || sending) {
            return;
        }

        setSending(true);
        setDraft('');

        try {
            const updated = await jsonRequest<InboxConversation>(
                sendConversationMessage.url(selectedId),
                { method: 'POST', body: { message: text } },
            );

            setThread(updated);
            reloadList();
        } catch {
            setDraft(text);
            toast.error('No se pudo enviar el mensaje.');
        } finally {
            setSending(false);
        }
    };

    const applyQuickResponse = (quickResponse: QuickResponseRecord) => {
        setDraft(quickResponse.body);
        setQuickOpen(false);
    };

    const createQuickResponse = async () => {
        if (quickForm.title.trim() === '' || quickForm.body.trim() === '') {
            toast.error('Completa el título y el mensaje.');

            return;
        }

        setSavingQuick(true);

        try {
            await jsonRequest(storeQuickResponse.url(), {
                method: 'POST',
                body: quickForm,
            });
            setQuickForm({ title: '', body: '' });
            quickResponses.reload();
            toast.success('Respuesta rápida creada.');
        } catch {
            toast.error('No se pudo crear la respuesta rápida.');
        } finally {
            setSavingQuick(false);
        }
    };

    const deactivateQuickResponse = async (id: number) => {
        try {
            await jsonRequest(destroyQuickResponse.url(id), {
                method: 'DELETE',
            });
            quickResponses.reload();
            toast.success('Respuesta rápida desactivada.');
        } catch {
            toast.error('No se pudo desactivar la respuesta rápida.');
        }
    };

    const canAccept =
        can('respond conversations') || can('respond assigned conversations');
    const canAssign = can('assign technicians');
    const canManageQuickResponses = can('respond conversations');
    const rows = list.data?.data ?? [];
    const isClosed = thread?.status === 'closed';
    const canReply =
        thread !== null &&
        !isClosed &&
        (can('respond conversations') ||
            (can('respond assigned conversations') &&
                thread.assigned_to === auth.user.id));
    const canManageThread =
        thread !== null &&
        !isClosed &&
        thread.status !== 'bot' &&
        (can('respond conversations') || thread.assigned_to === auth.user.id);

    return (
        <>
            <Head title="Bandeja de atención" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Bandeja de atención"
                    description="Conversaciones que requieren o reciben atención humana."
                >
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => list.reload()}
                        disabled={list.loading}
                    >
                        <RefreshCw
                            className={
                                list.loading ? 'animate-spin' : undefined
                            }
                        />
                        Actualizar
                    </Button>
                </PageHeader>

                <div className="grid gap-3 sm:grid-cols-3">
                    <SummaryCard
                        icon={Headset}
                        label="Sin asignar"
                        value={summary.pending}
                    />
                    <SummaryCard
                        icon={UserRoundCheck}
                        label="Mis conversaciones"
                        value={summary.mine}
                    />
                    <SummaryCard
                        icon={MessageSquare}
                        label="Con mensajes sin leer"
                        value={summary.unread}
                    />
                </div>

                <div className="grid min-h-0 gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
                    <Card
                        className={cn(
                            'flex h-[calc(100svh-17rem)] min-h-0 flex-col gap-0 overflow-hidden py-0',
                            selectedId !== null && 'hidden lg:flex',
                        )}
                    >
                        <div className="space-y-2 border-b p-3">
                            <div className="relative">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Buscar cliente o teléfono"
                                    className="pl-9"
                                    aria-label="Buscar conversaciones"
                                />
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <Select
                                    value={status}
                                    onValueChange={(value) => {
                                        setStatus(value);
                                        setPage(1);
                                    }}
                                >
                                    <SelectTrigger aria-label="Estado">
                                        <SelectValue placeholder="Estado" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos los estados
                                        </SelectItem>
                                        {Object.entries(
                                            conversationStatusLabels,
                                        ).map(([value, label]) => (
                                            <SelectItem
                                                key={value}
                                                value={value}
                                            >
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={scope}
                                    onValueChange={(value) => {
                                        setScope(value);
                                        setPage(1);
                                    }}
                                >
                                    <SelectTrigger aria-label="Bandeja">
                                        <SelectValue placeholder="Bandeja" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
                                        </SelectItem>
                                        <SelectItem value="pending">
                                            Sin asignar
                                        </SelectItem>
                                        <SelectItem value="mine">
                                            Mis conversaciones
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="min-h-0 flex-1 overflow-y-auto">
                            {list.loading && (
                                <div className="space-y-3 p-3">
                                    {Array.from({ length: 5 }).map(
                                        (_, index) => (
                                            <Skeleton
                                                key={`conversation-skeleton-${index}`}
                                                className="h-20 w-full"
                                            />
                                        ),
                                    )}
                                </div>
                            )}

                            {!list.loading && list.error !== null && (
                                <p className="p-4 text-sm text-destructive">
                                    {list.error}
                                </p>
                            )}

                            {!list.loading &&
                                list.error === null &&
                                rows.length === 0 && (
                                    <EmptyState
                                        icon={MessageSquare}
                                        title="No hay conversaciones"
                                        description="Ajusta los filtros o espera nuevas solicitudes de atención humana."
                                    />
                                )}

                            {!list.loading &&
                                rows.map((conversation) => (
                                    <button
                                        key={conversation.id}
                                        type="button"
                                        onClick={() =>
                                            selectConversation(conversation.id)
                                        }
                                        className={cn(
                                            'w-full border-b p-3 text-left transition-colors last:border-b-0 hover:bg-muted/60 focus-visible:bg-muted/60 focus-visible:outline-none',
                                            selectedId === conversation.id &&
                                                'bg-muted',
                                        )}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="truncate text-sm font-medium">
                                                {conversation.customer.name ??
                                                    'Cliente'}
                                            </span>
                                            <span className="shrink-0 text-xs text-muted-foreground">
                                                {formatTime(
                                                    conversation.last_message_at,
                                                )}
                                            </span>
                                        </div>

                                        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <Badge
                                                variant={
                                                    conversationStatusBadgeVariant[
                                                        conversation.status
                                                    ]
                                                }
                                            >
                                                {
                                                    conversationStatusLabels[
                                                        conversation.status
                                                    ]
                                                }
                                            </Badge>
                                            {conversation.priority === 'high' ||
                                            conversation.priority ===
                                                'urgent' ? (
                                                <Badge variant="outline">
                                                    {
                                                        conversationPriorityLabels[
                                                            conversation
                                                                .priority
                                                        ]
                                                    }
                                                </Badge>
                                            ) : null}
                                            {conversation.unread_count > 0 && (
                                                <Badge variant="destructive">
                                                    {conversation.unread_count}
                                                </Badge>
                                            )}
                                        </div>

                                        <p className="mt-1.5 line-clamp-1 text-xs text-muted-foreground">
                                            {senderLabel(
                                                conversation.last_message,
                                            )}
                                            {conversation.last_message !==
                                                null &&
                                                `: ${conversation.last_message.body}`}
                                        </p>

                                        <div className="mt-1.5 flex items-center justify-between gap-2 text-xs text-muted-foreground">
                                            <span className="truncate">
                                                {conversation.assignee?.name ??
                                                    'Sin asignar'}
                                            </span>
                                            {conversation.waiting_minutes !==
                                                null &&
                                                conversation.waiting_minutes >=
                                                    5 && (
                                                    <span
                                                        className={cn(
                                                            'flex shrink-0 items-center gap-1',
                                                            conversation.waiting_minutes >=
                                                                15 &&
                                                                'text-destructive',
                                                        )}
                                                    >
                                                        <Clock className="size-3" />
                                                        {waitingLabel(
                                                            conversation.waiting_minutes,
                                                        )}
                                                    </span>
                                                )}
                                        </div>
                                    </button>
                                ))}
                        </div>

                        <DataPagination
                            meta={list.data?.meta ?? null}
                            onPageChange={setPage}
                            disabled={list.loading}
                        />
                    </Card>

                    <Card
                        className={cn(
                            'flex h-[calc(100svh-17rem)] min-h-0 flex-col gap-0 overflow-hidden py-0',
                            selectedId === null && 'hidden lg:flex',
                        )}
                    >
                        {selectedId === null && (
                            <div className="flex flex-1 items-center justify-center">
                                <EmptyState
                                    icon={Headset}
                                    title="Selecciona una conversación"
                                    description="Elige un caso de la lista para ver el historial y responder."
                                />
                            </div>
                        )}

                        {selectedId !== null && threadLoading && (
                            <div className="space-y-4 p-4">
                                <Skeleton className="h-10 w-1/3" />
                                <Skeleton className="h-20 w-2/3" />
                                <Skeleton className="ml-auto h-14 w-1/2" />
                                <Skeleton className="h-16 w-3/4" />
                            </div>
                        )}

                        {selectedId !== null &&
                            !threadLoading &&
                            threadError !== null && (
                                <div className="flex flex-1 flex-col items-center justify-center gap-3 p-6 text-center">
                                    <p className="text-sm text-destructive">
                                        {threadError}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            void loadThread(selectedId)
                                        }
                                    >
                                        <RefreshCw />
                                        Reintentar
                                    </Button>
                                </div>
                            )}

                        {selectedId !== null &&
                            !threadLoading &&
                            threadError === null &&
                            thread !== null && (
                                <>
                                    <div className="space-y-3 border-b p-4">
                                        <div className="flex items-start gap-2">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="lg:hidden"
                                                onClick={clearSelection}
                                                aria-label="Volver a la lista"
                                            >
                                                <ArrowLeft />
                                            </Button>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h2 className="truncate text-base font-semibold">
                                                        {thread.customer.name ??
                                                            'Cliente'}
                                                    </h2>
                                                    <Badge
                                                        variant={
                                                            conversationStatusBadgeVariant[
                                                                thread.status
                                                            ]
                                                        }
                                                    >
                                                        {
                                                            conversationStatusLabels[
                                                                thread.status
                                                            ]
                                                        }
                                                    </Badge>
                                                </div>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        thread.customer.phone,
                                                        thread.customer.email,
                                                        thread.channel.name,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') ||
                                                        'Sin datos de contacto'}
                                                </p>
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    Asignada a:{' '}
                                                    {thread.assignee?.name ??
                                                        'nadie'}
                                                    {thread.last_message_at !==
                                                        null &&
                                                        ` · Último mensaje ${formatDateTime(thread.last_message_at)}`}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap gap-2">
                                            {thread.status ===
                                                'human_requested' &&
                                                canAccept && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() =>
                                                            void accept()
                                                        }
                                                        disabled={
                                                            actionProcessing
                                                        }
                                                    >
                                                        <UserRoundCheck />
                                                        Tomar conversación
                                                    </Button>
                                                )}

                                            {canAssign && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setAssignOpen(true)
                                                    }
                                                    disabled={actionProcessing}
                                                >
                                                    <UserRoundCheck />
                                                    Asignar
                                                </Button>
                                            )}

                                            {canManageThread && (
                                                <>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setConfirmAction(
                                                                'return',
                                                            )
                                                        }
                                                        disabled={
                                                            actionProcessing
                                                        }
                                                    >
                                                        <Undo2 />
                                                        Devolver al bot
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() =>
                                                            setConfirmAction(
                                                                'close',
                                                            )
                                                        }
                                                        disabled={
                                                            actionProcessing
                                                        }
                                                    >
                                                        <XCircle />
                                                        Cerrar
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    <div className="min-h-0 flex-1 space-y-3 overflow-y-auto bg-muted/30 p-4">
                                        {thread.messages.length === 0 && (
                                            <p className="py-8 text-center text-sm text-muted-foreground">
                                                La conversación aún no tiene
                                                mensajes.
                                            </p>
                                        )}

                                        {thread.messages.map((message) => (
                                            <ThreadMessage
                                                key={message.id}
                                                message={message}
                                            />
                                        ))}

                                        <div ref={bottomRef} />
                                    </div>

                                    <div className="border-t p-3">
                                        {isClosed ? (
                                            <p className="text-sm text-muted-foreground">
                                                La conversación está cerrada. Ya
                                                no se pueden enviar mensajes.
                                            </p>
                                        ) : (
                                            <form
                                                onSubmit={send}
                                                className="space-y-2"
                                            >
                                                <Textarea
                                                    value={draft}
                                                    onChange={(event) =>
                                                        setDraft(
                                                            event.target.value,
                                                        )
                                                    }
                                                    placeholder={
                                                        canReply
                                                            ? 'Escribe una respuesta al cliente'
                                                            : 'Toma o recibe la conversación para responder'
                                                    }
                                                    rows={3}
                                                    maxLength={2000}
                                                    disabled={
                                                        !canReply || sending
                                                    }
                                                    aria-label="Respuesta"
                                                    onKeyDown={(event) => {
                                                        if (
                                                            event.key ===
                                                                'Enter' &&
                                                            !event.shiftKey
                                                        ) {
                                                            event.preventDefault();
                                                            event.currentTarget.form?.requestSubmit();
                                                        }
                                                    }}
                                                />
                                                <div className="flex items-center justify-between gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setQuickOpen(true)
                                                        }
                                                        disabled={
                                                            !canReply || sending
                                                        }
                                                    >
                                                        <Zap />
                                                        Respuestas rápidas
                                                    </Button>
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        disabled={
                                                            !canReply ||
                                                            sending ||
                                                            draft.trim() === ''
                                                        }
                                                    >
                                                        <Send />
                                                        {sending
                                                            ? 'Enviando…'
                                                            : 'Enviar'}
                                                    </Button>
                                                </div>
                                            </form>
                                        )}
                                    </div>
                                </>
                            )}
                    </Card>
                </div>
            </div>

            <Dialog open={assignOpen} onOpenChange={setAssignOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Asignar conversación</DialogTitle>
                        <DialogDescription>
                            El técnico seleccionado recibirá una notificación y
                            podrá responder desde su bandeja.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-2">
                        <Label htmlFor="assign-agent">Responsable</Label>
                        <Select value={agentId} onValueChange={setAgentId}>
                            <SelectTrigger id="assign-agent">
                                <SelectValue placeholder="Selecciona un responsable" />
                            </SelectTrigger>
                            <SelectContent>
                                {(agents.data?.data ?? []).map((agent) => (
                                    <SelectItem
                                        key={agent.id}
                                        value={String(agent.id)}
                                    >
                                        {agent.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {agents.loading && (
                            <p className="text-xs text-muted-foreground">
                                Cargando responsables…
                            </p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setAssignOpen(false)}
                            disabled={actionProcessing}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            onClick={() => void assign()}
                            disabled={actionProcessing || agentId === ''}
                        >
                            Asignar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={quickOpen} onOpenChange={setQuickOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Respuestas rápidas</DialogTitle>
                        <DialogDescription>
                            Selecciona una plantilla para completar la
                            respuesta.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="max-h-80 space-y-2 overflow-y-auto">
                        {quickResponses.loading && (
                            <Skeleton className="h-16 w-full" />
                        )}

                        {!quickResponses.loading &&
                            (quickResponses.data ?? []).length === 0 && (
                                <p className="py-4 text-center text-sm text-muted-foreground">
                                    No hay respuestas rápidas activas.
                                </p>
                            )}

                        {(quickResponses.data ?? []).map((quickResponse) => (
                            <button
                                key={quickResponse.id}
                                type="button"
                                className="w-full rounded-md border p-3 text-left transition-colors hover:bg-muted"
                                onClick={() =>
                                    applyQuickResponse(quickResponse)
                                }
                            >
                                <p className="text-sm font-medium">
                                    {quickResponse.title}
                                </p>
                                <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                    {quickResponse.body}
                                </p>
                            </button>
                        ))}
                    </div>

                    <DialogFooter className="sm:justify-between">
                        {canManageQuickResponses ? (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setQuickOpen(false);
                                    setQuickManagerOpen(true);
                                }}
                            >
                                Gestionar plantillas
                            </Button>
                        ) : (
                            <span />
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setQuickOpen(false)}
                        >
                            Cerrar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={quickManagerOpen} onOpenChange={setQuickManagerOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Plantillas de respuesta</DialogTitle>
                        <DialogDescription>
                            Las plantillas activas están disponibles para todo
                            el equipo de soporte.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="max-h-72 space-y-2 overflow-y-auto">
                        {(quickResponses.data ?? []).map((quickResponse) => (
                            <div
                                key={quickResponse.id}
                                className="flex items-start justify-between gap-3 rounded-md border p-3"
                            >
                                <div className="min-w-0">
                                    <p className="text-sm font-medium">
                                        {quickResponse.title}
                                    </p>
                                    <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                                        {quickResponse.body}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        void deactivateQuickResponse(
                                            quickResponse.id,
                                        )
                                    }
                                >
                                    Desactivar
                                </Button>
                            </div>
                        ))}
                    </div>

                    <div className="space-y-2 border-t pt-3">
                        <p className="text-sm font-medium">Nueva plantilla</p>
                        <div className="space-y-1">
                            <Label htmlFor="quick-title">Título</Label>
                            <Input
                                id="quick-title"
                                value={quickForm.title}
                                onChange={(event) =>
                                    setQuickForm((current) => ({
                                        ...current,
                                        title: event.target.value,
                                    }))
                                }
                                maxLength={80}
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="quick-body">Mensaje</Label>
                            <Textarea
                                id="quick-body"
                                value={quickForm.body}
                                onChange={(event) =>
                                    setQuickForm((current) => ({
                                        ...current,
                                        body: event.target.value,
                                    }))
                                }
                                rows={3}
                                maxLength={2000}
                            />
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => void createQuickResponse()}
                            disabled={savingQuick}
                        >
                            <CheckCircle2 />
                            {savingQuick ? 'Guardando…' : 'Guardar plantilla'}
                        </Button>
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setQuickManagerOpen(false)}
                        >
                            Cerrar
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={confirmAction !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setConfirmAction(null);
                    }
                }}
                title={
                    confirmAction === 'return'
                        ? 'Devolver al bot'
                        : 'Cerrar conversación'
                }
                description={
                    confirmAction === 'return'
                        ? 'El asistente virtual volverá a responder y la conversación dejará de estar asignada.'
                        : 'La conversación quedará cerrada y no se podrán enviar más mensajes.'
                }
                confirmLabel={
                    confirmAction === 'return'
                        ? 'Devolver al bot'
                        : 'Cerrar conversación'
                }
                destructive={confirmAction === 'close'}
                processing={actionProcessing}
                onConfirm={() => void confirmThreadAction()}
            />
        </>
    );
}

function SummaryCard({
    icon: Icon,
    label,
    value,
}: {
    icon: LucideIcon;
    label: string;
    value: number;
}) {
    return (
        <Card className="flex flex-row items-center gap-3 px-4 py-3">
            <div className="rounded-md bg-muted p-2 text-muted-foreground">
                <Icon className="size-4" />
            </div>
            <div>
                <p className="text-xs text-muted-foreground">{label}</p>
                <p className="text-lg font-semibold">{value}</p>
            </div>
        </Card>
    );
}

function ThreadMessage({ message }: { message: InboxMessage }) {
    if (message.sender_type === 'system') {
        return (
            <p className="text-center text-xs text-muted-foreground">
                {message.body}
            </p>
        );
    }

    const isAgent = message.sender_type === 'agent';
    const isBot = message.sender_type === 'bot';

    return (
        <div className={cn('flex items-start gap-2', isAgent && 'justify-end')}>
            {!isAgent && (
                <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    {isBot ? (
                        <Bot className="size-4" />
                    ) : (
                        <UserRound className="size-4" />
                    )}
                </div>
            )}

            <div
                className={cn(
                    'max-w-[85%] space-y-1 rounded-2xl px-3 py-2 text-sm shadow-xs',
                    isAgent
                        ? 'rounded-tr-sm bg-primary text-primary-foreground'
                        : 'rounded-tl-sm border bg-card',
                )}
            >
                {!isAgent && (
                    <p className="text-[11px] font-medium text-muted-foreground">
                        {message.sender_name ??
                            (isBot ? 'Asistente' : 'Cliente')}
                    </p>
                )}
                <p className="whitespace-pre-line">{message.body}</p>
                <p
                    className={cn(
                        'text-[11px]',
                        isAgent
                            ? 'text-primary-foreground/70'
                            : 'text-muted-foreground',
                    )}
                >
                    {formatTime(message.sent_at)}
                </p>
            </div>

            {isAgent && (
                <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                    <UserRoundCheck className="size-4" />
                </div>
            )}
        </div>
    );
}

InboxIndex.layout = {
    breadcrumbs: [
        {
            title: 'Bandeja',
            href: inboxPage(),
        },
    ],
};
