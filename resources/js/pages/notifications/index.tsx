import { Head, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck, Circle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    index as notificationsApi,
    markAllRead as markAllNotificationsRead,
    markRead as markNotificationRead,
} from '@/actions/App/Http/Controllers/Api/NotificationController';
import { DataPagination } from '@/components/admin/data-pagination';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useApiList } from '@/hooks/use-api-list';
import { formatDateTime } from '@/lib/format';
import { jsonRequest } from '@/lib/http';
import { cn } from '@/lib/utils';
import { index as notificationsPage } from '@/routes/notifications';
import type { AppNotification } from '@/types';

export default function NotificationsIndex() {
    const { notifications } = usePage().props;
    const [page, setPage] = useState(1);
    const [unreadCount, setUnreadCount] = useState(
        notifications.unread_count ?? 0,
    );
    const [processingId, setProcessingId] = useState<string | null>(null);
    const [processingAll, setProcessingAll] = useState(false);

    const { data, loading, error, reload } = useApiList<AppNotification>(
        notificationsApi.url(),
        { page },
    );

    const rows = data?.data ?? [];

    const markRead = async (notification: AppNotification) => {
        if (notification.read_at !== null) {
            return;
        }

        setProcessingId(notification.id);

        try {
            await jsonRequest(markNotificationRead.url(notification.id), {
                method: 'POST',
            });
            setUnreadCount((current) => Math.max(0, current - 1));
            reload();
        } catch {
            toast.error('No se pudo marcar la notificación.');
        } finally {
            setProcessingId(null);
        }
    };

    const open = async (notification: AppNotification) => {
        await markRead(notification);

        if (notification.url !== null) {
            router.visit(notification.url);
        }
    };

    const markAllRead = async () => {
        setProcessingAll(true);

        try {
            await jsonRequest(markAllNotificationsRead.url(), {
                method: 'POST',
            });
            setUnreadCount(0);
            reload();
            toast.success('Notificaciones marcadas como leídas.');
        } catch {
            toast.error('No se pudieron marcar las notificaciones.');
        } finally {
            setProcessingAll(false);
        }
    };

    return (
        <>
            <Head title="Notificaciones" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Notificaciones"
                    description="Historial de avisos de conversaciones y actividad de soporte."
                >
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => void markAllRead()}
                        disabled={processingAll || unreadCount === 0}
                    >
                        <CheckCheck />
                        Marcar todas como leídas
                    </Button>
                </PageHeader>

                <Card className="gap-0 overflow-hidden py-0">
                    <div className="flex items-center justify-between gap-3 border-b px-4 py-3">
                        <p className="text-sm text-muted-foreground">
                            {unreadCount === 0
                                ? 'No tienes notificaciones sin leer.'
                                : `${unreadCount} notificación${unreadCount === 1 ? '' : 'es'} sin leer.`}
                        </p>
                        {unreadCount > 0 && (
                            <Badge variant="secondary">
                                {unreadCount} nuevas
                            </Badge>
                        )}
                    </div>

                    {error !== null && (
                        <p className="p-4 text-sm text-destructive">{error}</p>
                    )}

                    {loading && (
                        <div className="space-y-3 p-4">
                            {Array.from({ length: 5 }).map((_, index) => (
                                <Skeleton
                                    key={`notification-skeleton-${index}`}
                                    className="h-16 w-full"
                                />
                            ))}
                        </div>
                    )}

                    {!loading && rows.length === 0 && error === null && (
                        <EmptyState
                            icon={Bell}
                            title="No hay notificaciones"
                            description="Los avisos de conversaciones asignadas o mensajes nuevos aparecerán aquí."
                        />
                    )}

                    {!loading && rows.length > 0 && (
                        <ul className="divide-y">
                            {rows.map((notification) => {
                                const isUnread = notification.read_at === null;

                                return (
                                    <li
                                        key={notification.id}
                                        className={cn(
                                            'flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between',
                                            isUnread && 'bg-muted/40',
                                        )}
                                    >
                                        <div className="flex min-w-0 items-start gap-3">
                                            <Circle
                                                className={cn(
                                                    'mt-1 size-2 shrink-0',
                                                    isUnread
                                                        ? 'fill-primary text-primary'
                                                        : 'fill-transparent text-muted-foreground/40',
                                                )}
                                                aria-hidden="true"
                                            />
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <p className="text-sm font-medium">
                                                        {notification.title}
                                                    </p>
                                                    {isUnread && (
                                                        <Badge variant="secondary">
                                                            Nueva
                                                        </Badge>
                                                    )}
                                                </div>
                                                <p className="text-sm text-muted-foreground">
                                                    {notification.body}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        notification.created_at,
                                                    )}
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 items-center gap-2 sm:pl-3">
                                            {notification.url !== null && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        void open(notification)
                                                    }
                                                >
                                                    Abrir
                                                </Button>
                                            )}
                                            {isUnread && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={
                                                        processingId ===
                                                        notification.id
                                                    }
                                                    onClick={() =>
                                                        void markRead(
                                                            notification,
                                                        )
                                                    }
                                                >
                                                    Marcar leída
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <DataPagination
                        meta={data?.meta ?? null}
                        onPageChange={setPage}
                        disabled={loading}
                    />
                </Card>
            </div>
        </>
    );
}

NotificationsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Notificaciones',
            href: notificationsPage(),
        },
    ],
};
