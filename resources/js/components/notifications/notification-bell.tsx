import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    index as notificationsApi,
    markAllRead as markAllNotificationsRead,
    markRead as markNotificationRead,
} from '@/actions/App/Http/Controllers/Api/NotificationController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDateTime } from '@/lib/format';
import { jsonRequest } from '@/lib/http';
import { cn } from '@/lib/utils';
import { index as notificationsPage } from '@/routes/notifications';
import type { AppNotification, NotificationListResponse } from '@/types';

const POLL_INTERVAL = 30_000;

export function NotificationBell() {
    const { notifications } = usePage().props;
    const [items, setItems] = useState<AppNotification[]>(
        notifications.items ?? [],
    );
    const [unreadCount, setUnreadCount] = useState(
        notifications.unread_count ?? 0,
    );
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        setItems(notifications.items ?? []);
        setUnreadCount(notifications.unread_count ?? 0);
    }, [notifications]);

    useEffect(() => {
        let cancelled = false;

        const refresh = async () => {
            try {
                const data = await jsonRequest<NotificationListResponse>(
                    notificationsApi.url(),
                );

                if (!cancelled) {
                    setItems(data.data.slice(0, 5));
                    setUnreadCount(data.unread_count);
                }
            } catch {
                // The next poll retries; the bell keeps its last known state.
            }
        };

        const timer = window.setInterval(refresh, POLL_INTERVAL);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
        };
    }, []);

    const openNotification = async (notification: AppNotification) => {
        setProcessing(true);

        try {
            if (notification.read_at === null) {
                await jsonRequest(markNotificationRead.url(notification.id), {
                    method: 'POST',
                });

                setItems((current) =>
                    current.map((item) =>
                        item.id === notification.id
                            ? {
                                  ...item,
                                  read_at: new Date().toISOString(),
                              }
                            : item,
                    ),
                );
                setUnreadCount((current) => Math.max(0, current - 1));
            }

            setOpen(false);

            if (notification.url !== null) {
                router.visit(notification.url);
            }
        } catch {
            toast.error('No se pudo abrir la notificación.');
        } finally {
            setProcessing(false);
        }
    };

    const markAllRead = async () => {
        setProcessing(true);

        try {
            await jsonRequest(markAllNotificationsRead.url(), {
                method: 'POST',
            });

            setItems((current) =>
                current.map((item) => ({
                    ...item,
                    read_at: item.read_at ?? new Date().toISOString(),
                })),
            );
            setUnreadCount(0);
        } catch {
            toast.error('No se pudieron marcar las notificaciones.');
        } finally {
            setProcessing(false);
        }
    };

    return (
        <DropdownMenu open={open} onOpenChange={setOpen}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={
                        unreadCount > 0
                            ? `Notificaciones, ${unreadCount} sin leer`
                            : 'Notificaciones'
                    }
                >
                    <Bell className="size-5" />
                    {unreadCount > 0 && (
                        <Badge
                            variant="destructive"
                            className="absolute -top-1 -right-1 h-4 min-w-4 rounded-full px-1 text-[10px] leading-none"
                        >
                            {unreadCount > 9 ? '9+' : unreadCount}
                        </Badge>
                    )}
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="w-80">
                <div className="flex items-center justify-between gap-2 px-2 py-1.5">
                    <span className="text-sm font-semibold">
                        Notificaciones
                    </span>
                    {unreadCount > 0 && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => void markAllRead()}
                            disabled={processing}
                        >
                            <CheckCheck />
                            Marcar leídas
                        </Button>
                    )}
                </div>
                <DropdownMenuSeparator />

                {items.length === 0 && (
                    <p className="px-2 py-8 text-center text-sm text-muted-foreground">
                        No tienes notificaciones.
                    </p>
                )}

                {items.map((notification) => (
                    <DropdownMenuItem
                        key={notification.id}
                        className={cn(
                            'flex cursor-pointer flex-col items-start gap-1 py-2',
                            notification.read_at === null && 'bg-muted/50',
                        )}
                        onSelect={(event) => {
                            event.preventDefault();
                            void openNotification(notification);
                        }}
                    >
                        <span className="flex w-full items-start justify-between gap-2">
                            <span className="text-sm font-medium">
                                {notification.title}
                            </span>
                            {notification.read_at === null && (
                                <span
                                    className="mt-1 size-2 shrink-0 rounded-full bg-primary"
                                    aria-label="Sin leer"
                                />
                            )}
                        </span>
                        <span className="line-clamp-2 text-xs text-muted-foreground">
                            {notification.body}
                        </span>
                        <span className="text-[11px] text-muted-foreground">
                            {formatDateTime(notification.created_at)}
                        </span>
                    </DropdownMenuItem>
                ))}

                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link
                        href={notificationsPage()}
                        className="w-full justify-center text-sm font-medium"
                    >
                        Ver todas
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
