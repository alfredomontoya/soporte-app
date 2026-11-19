import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Bot,
    Headset,
    MapPin,
    RefreshCw,
    Send,
    UserRound,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { home } from '@/routes';
import type { ChatConversation, ChatMessage } from '@/types';

const TOKEN_KEY = 'support.chat.token';

export type ChatPrefill = {
    categoryId: number;
    serviceId: number;
};

type ChatWidgetProps = {
    embedded?: boolean;
    prefill?: ChatPrefill | null;
};

class ChatHttpError extends Error {
    constructor(public readonly status: number) {
        super(`HTTP ${status}`);
    }
}

function readCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(
        new RegExp(`(?:^|;\\s*)${name}=([^;]*)`),
    );

    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * The chat endpoints are public, but they still run through the web group, so
 * every mutation needs the Laravel CSRF token stored in the cookie.
 */
async function chatRequest<T>(
    url: string,
    { method = 'GET', body }: { method?: 'GET' | 'POST'; body?: object } = {},
): Promise<T> {
    const csrf = readCookie('XSRF-TOKEN');
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new ChatHttpError(response.status);
    }

    return (await response.json()) as T;
}

export function ChatWidget({
    embedded = false,
    prefill = null,
}: ChatWidgetProps) {
    const [conversation, setConversation] = useState<ChatConversation | null>(
        null,
    );
    const [loading, setLoading] = useState(true);
    const [sending, setSending] = useState(false);
    const [locating, setLocating] = useState(false);
    const [pending, setPending] = useState<string | null>(null);
    const [draft, setDraft] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [reloadKey, setReloadKey] = useState(0);
    const bottomRef = useRef<HTMLDivElement>(null);
    const lastPrefillSignature = useRef<string | null>(null);
    const appliedPrefill = useRef<string | null>(null);
    const inputId = useId();

    const prefillSignature =
        prefill === null ? '' : `${prefill.categoryId}:${prefill.serviceId}`;

    const store = useCallback((next: ChatConversation) => {
        setConversation(next);
        window.localStorage.setItem(TOKEN_KEY, next.token);
    }, []);

    const applyPrefill = useCallback(
        async (started: ChatConversation, signature: string) => {
            if (
                prefill === null ||
                appliedPrefill.current === `${started.token}:${signature}` ||
                !started.is_bot_active ||
                started.messages.length !== 1
            ) {
                return started;
            }

            appliedPrefill.current = `${started.token}:${signature}`;

            let current = started;
            const steps = [
                `category:${prefill.categoryId}`,
                `service:${prefill.serviceId}`,
            ];

            for (const message of steps) {
                current = await chatRequest<ChatConversation>(
                    `/api/chat/${current.token}/messages`,
                    { method: 'POST', body: { message } },
                );
            }

            return current;
        },
        [prefill],
    );

    useEffect(() => {
        let cancelled = false;

        const load = async () => {
            setLoading(true);
            setError(null);

            // A new prefill means a new quote: start a fresh conversation
            // instead of trying to rewind a flow that is already in progress.
            if (
                prefillSignature !== '' &&
                lastPrefillSignature.current !== prefillSignature
            ) {
                window.localStorage.removeItem(TOKEN_KEY);
            }
            lastPrefillSignature.current = prefillSignature;

            const token = window.localStorage.getItem(TOKEN_KEY);

            try {
                let current: ChatConversation | null = null;

                if (token !== null) {
                    try {
                        current = await chatRequest<ChatConversation>(
                            `/api/chat/${token}`,
                        );
                    } catch (requestError) {
                        if (
                            !(requestError instanceof ChatHttpError) ||
                            requestError.status !== 404
                        ) {
                            throw requestError;
                        }

                        window.localStorage.removeItem(TOKEN_KEY);
                    }
                }

                current ??= await chatRequest<ChatConversation>('/api/chat', {
                    method: 'POST',
                });

                const ready = await applyPrefill(current, prefillSignature);

                if (!cancelled) {
                    store(ready);
                }
            } catch {
                if (!cancelled) {
                    setError(
                        'No pudimos iniciar el chat. Revisa tu conexión e inténtalo de nuevo.',
                    );
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        };

        void load();

        return () => {
            cancelled = true;
        };
    }, [applyPrefill, prefillSignature, reloadKey, store]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({
            behavior: 'smooth',
            block: 'end',
        });
    }, [conversation?.messages.length, pending]);

    const send = useCallback(
        async (
            message: string,
            coordinates?: { latitude: number; longitude: number },
        ) => {
            const text = message.trim();
            const token = conversation?.token;

            if (token === undefined || text === '' || sending) {
                return;
            }

            setSending(true);
            setPending(text);
            setDraft('');
            setError(null);

            try {
                const next = await chatRequest<ChatConversation>(
                    `/api/chat/${token}/messages`,
                    { method: 'POST', body: { message: text, ...coordinates } },
                );
                store(next);
            } catch {
                setDraft(text);
                setError(
                    'No pudimos enviar tu mensaje. Inténtalo de nuevo en unos segundos.',
                );
            } finally {
                setPending(null);
                setSending(false);
            }
        },
        [conversation?.token, sending, store],
    );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void send(draft);
    };

    const shareLocation = () => {
        if (!('geolocation' in navigator)) {
            toast.error('Tu navegador no permite compartir la ubicación.');

            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setLocating(false);
                void send(
                    draft.trim() === '' ? 'Ubicación compartida' : draft,
                    {
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                    },
                );
            },
            () => {
                setLocating(false);
                toast.error(
                    'No pudimos obtener tu ubicación. Escribe la dirección o las coordenadas.',
                );
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    };

    const requestHuman = async () => {
        const token = conversation?.token;

        if (token === undefined) {
            return;
        }

        try {
            const next = await chatRequest<ChatConversation>(
                `/api/chat/${token}/human`,
                { method: 'POST' },
            );
            store(next);
            toast.success('Un asesor revisará tu conversación.');
        } catch {
            toast.error('No pudimos solicitar un asesor. Inténtalo de nuevo.');
        }
    };

    const messages = conversation?.messages ?? [];
    const lastBotMessage = [...messages]
        .reverse()
        .find((message) => message.sender === 'bot');
    const isBotActive = conversation?.is_bot_active ?? false;
    const inputDisabled = !isBotActive || sending || loading;

    return (
        <div
            className={
                embedded
                    ? 'flex h-full min-h-0 flex-col bg-muted/40 text-foreground'
                    : 'flex h-svh flex-col bg-muted/40 text-foreground'
            }
        >
            <header className="border-b bg-background">
                <div className="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-3">
                    <div className="flex min-w-0 items-center gap-3">
                        {!embedded && (
                            <Button
                                asChild
                                variant="ghost"
                                size="icon"
                                className="shrink-0"
                            >
                                <Link
                                    href={home()}
                                    aria-label="Volver al inicio"
                                >
                                    <ArrowLeft />
                                </Link>
                            </Button>
                        )}
                        <div className="min-w-0">
                            <p className="truncate text-sm font-semibold">
                                Asistente de soporte
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                Cotiza y registra tu solicitud en minutos
                            </p>
                        </div>
                    </div>

                    {conversation !== null &&
                        (isBotActive ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => void requestHuman()}
                            >
                                <Headset />
                                <span className="hidden sm:inline">
                                    Hablar con un asesor
                                </span>
                                <span className="sm:hidden">Asesor</span>
                            </Button>
                        ) : (
                            <Badge variant="secondary">
                                <UserRound />
                                Atención humana
                            </Badge>
                        ))}
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col overflow-hidden px-4">
                <section
                    aria-label="Conversación"
                    aria-live="polite"
                    role="log"
                    className="min-h-0 flex-1 space-y-4 overflow-y-auto py-4"
                >
                    {loading && <ChatSkeleton />}

                    {!loading && conversation === null && (
                        <div className="mx-auto mt-16 max-w-sm space-y-4 text-center">
                            <div className="mx-auto flex size-12 items-center justify-center rounded-full bg-muted">
                                <Bot className="size-6 text-muted-foreground" />
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {error ??
                                    'El asistente no está disponible en este momento.'}
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setReloadKey((current) => current + 1)
                                }
                            >
                                <RefreshCw />
                                Reintentar
                            </Button>
                        </div>
                    )}

                    {messages.map((message) => (
                        <div key={message.id} className="space-y-2">
                            <MessageBubble message={message} />

                            {message.id === lastBotMessage?.id &&
                                message.options.length > 0 &&
                                isBotActive &&
                                !sending && (
                                    <div className="grid gap-2 pl-10 sm:grid-cols-2">
                                        {message.options.map((option) => (
                                            <Button
                                                key={option.value}
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="h-auto justify-start py-2 text-left whitespace-normal"
                                                onClick={() =>
                                                    void send(option.value)
                                                }
                                            >
                                                {option.label}
                                            </Button>
                                        ))}
                                    </div>
                                )}

                            {message.id === lastBotMessage?.id &&
                                message.kind === 'address' &&
                                isBotActive && (
                                    <div className="pl-10">
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            onClick={shareLocation}
                                            disabled={locating || sending}
                                        >
                                            <MapPin />
                                            {locating
                                                ? 'Obteniendo ubicación…'
                                                : 'Usar mi ubicación'}
                                        </Button>
                                    </div>
                                )}
                        </div>
                    ))}

                    {pending !== null && <CustomerBubble body={pending} />}

                    {sending && <TypingIndicator />}

                    <div ref={bottomRef} />
                </section>

                <div className="border-t bg-background py-3">
                    {error !== null && conversation !== null && (
                        <p
                            className="mb-2 text-sm text-destructive"
                            role="alert"
                        >
                            {error}
                        </p>
                    )}

                    {!isBotActive && conversation !== null && (
                        <p className="mb-2 text-sm text-muted-foreground">
                            Un asesor tomó la conversación. El asistente volverá
                            a responder cuando la atención humana finalice.
                        </p>
                    )}

                    <form onSubmit={submit} className="flex items-center gap-2">
                        <label htmlFor={inputId} className="sr-only">
                            Mensaje
                        </label>
                        <Input
                            id={inputId}
                            value={draft}
                            onChange={(event) => setDraft(event.target.value)}
                            placeholder={
                                isBotActive
                                    ? 'Escribe tu mensaje'
                                    : 'Esperando a un asesor'
                            }
                            autoComplete="off"
                            maxLength={2000}
                            disabled={inputDisabled}
                        />
                        <Button
                            type="submit"
                            size="icon"
                            aria-label="Enviar mensaje"
                            disabled={inputDisabled || draft.trim() === ''}
                        >
                            <Send />
                        </Button>
                    </form>
                </div>
            </main>
        </div>
    );
}

function MessageBubble({ message }: { message: ChatMessage }) {
    if (message.sender === 'customer') {
        return <CustomerBubble body={message.body} />;
    }

    const isAgent = message.sender === 'agent';
    const isAi = message.kind === 'ai';

    return (
        <div className="flex items-start gap-2">
            <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                {isAgent ? (
                    <UserRound className="size-4" />
                ) : (
                    <Bot className="size-4" />
                )}
            </div>
            <div className="max-w-[85%] rounded-2xl rounded-tl-sm border bg-card px-4 py-2 text-sm whitespace-pre-line shadow-xs">
                {isAi && (
                    <Badge variant="secondary" className="mb-1">
                        IA
                    </Badge>
                )}
                {message.body}
            </div>
        </div>
    );
}

function CustomerBubble({ body }: { body: string }) {
    return (
        <div className="flex justify-end">
            <div className="max-w-[85%] rounded-2xl rounded-tr-sm bg-primary px-4 py-2 text-sm whitespace-pre-line text-primary-foreground shadow-xs">
                {body}
            </div>
        </div>
    );
}

function TypingIndicator() {
    return (
        <div className="flex items-center gap-2 text-xs text-muted-foreground">
            <div className="flex size-8 items-center justify-center rounded-full bg-primary/10 text-primary">
                <Bot className="size-4" />
            </div>
            <span className="flex items-center gap-1">
                El asistente está escribiendo
                <span className="animate-pulse">…</span>
            </span>
        </div>
    );
}

function ChatSkeleton() {
    return (
        <div className="space-y-4" aria-hidden="true">
            <div className="flex items-start gap-2">
                <Skeleton className="size-8 rounded-full" />
                <Skeleton className="h-16 w-2/3 rounded-2xl" />
            </div>
            <div className="flex justify-end">
                <Skeleton className="h-10 w-1/2 rounded-2xl" />
            </div>
            <div className="flex items-start gap-2">
                <Skeleton className="size-8 rounded-full" />
                <Skeleton className="h-10 w-1/3 rounded-2xl" />
            </div>
        </div>
    );
}
