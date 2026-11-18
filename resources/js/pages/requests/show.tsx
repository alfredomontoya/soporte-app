import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarClock,
    CheckCircle2,
    Clock,
    FileText,
    MapPin,
    Play,
    Send,
    UserRound,
    XCircle,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    changeStatus as changeRequestStatus,
    show as requestApi,
} from '@/actions/App/Http/Controllers/Api/ServiceRequestController';
import { changeStatus as changeVisitStatus } from '@/actions/App/Http/Controllers/Api/VisitController';
import { ConfirmDialog } from '@/components/admin/confirm-dialog';
import { PageHeader } from '@/components/admin/page-header';
import { VisitDialog } from '@/components/scheduling/visit-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { Skeleton } from '@/components/ui/skeleton';
import { useApiResource } from '@/hooks/use-api-list';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';
import { index as requestsPage } from '@/routes/requests';
import type {
    RequestAction,
    ServiceRequestRecord,
    ServiceRequestStatus,
    ServiceRequestVisit,
    ServiceVisitRecord,
    VisitAction,
} from '@/types';
import {
    requestStatusBadgeVariant,
    requestStatusLabels,
    visitStatusBadgeVariant,
    visitStatusLabels,
} from '@/types/support';

type RequestActionForm = {
    action: string;
    note: string;
};

type VisitActionForm = {
    action: string;
    note: string;
};

export default function RequestShow() {
    const { url, props } = usePage();
    const permissions = props.auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const id = Number(
        url
            .split('?')[0]
            .split('/')
            .filter((segment) => segment !== '')
            .pop(),
    );

    const {
        data: request,
        loading,
        error,
        reload,
    } = useApiResource<ServiceRequestRecord>(requestApi.url(id));

    const requestAction = useHttp<RequestActionForm, ServiceRequestRecord>({
        action: '',
        note: '',
    });
    const visitAction = useHttp<VisitActionForm, ServiceVisitRecord>({
        action: '',
        note: '',
    });

    const [scheduleOpen, setScheduleOpen] = useState(false);
    const [editingVisit, setEditingVisit] =
        useState<ServiceRequestVisit | null>(null);
    const [cancelTarget, setCancelTarget] = useState<
        { type: 'request' } | { type: 'visit'; visitId: number } | null
    >(null);

    const canManage = can('manage requests');
    const canSchedule = canManage || can('schedule visits');
    const canUpdateVisit = canManage || can('update job status');

    const runRequestAction = (action: RequestAction, note = '') => {
        requestAction.setData({ action, note });

        void requestAction.post(changeRequestStatus.url(id), {
            onSuccess: () => {
                toast.success('Solicitud actualizada.');
                setCancelTarget(null);
                reload();
            },
            onError: () => toast.error('No se pudo actualizar la solicitud.'),
        });
    };

    const runVisitAction = (visitId: number, action: VisitAction) => {
        visitAction.setData({ action, note: '' });

        void visitAction.post(changeVisitStatus.url(visitId), {
            onSuccess: () => {
                toast.success('Visita actualizada.');
                setCancelTarget(null);
                reload();
            },
            onError: () => toast.error('No se pudo actualizar la visita.'),
        });
    };

    const confirmCancel = () => {
        if (cancelTarget === null) {
            return;
        }

        if (cancelTarget.type === 'request') {
            runRequestAction('cancel', 'Cancelada desde el detalle.');
            return;
        }

        runVisitAction(cancelTarget.visitId, 'cancel');
    };

    if (loading) {
        return (
            <>
                <Head title="Solicitud" />
                <div className="flex h-full flex-1 flex-col gap-4 p-4">
                    <Skeleton className="h-10 w-64" />
                    <Skeleton className="h-48 w-full" />
                    <Skeleton className="h-64 w-full" />
                </div>
            </>
        );
    }

    if (error || request === null) {
        return (
            <>
                <Head title="Solicitud" />
                <div className="flex h-full flex-1 flex-col gap-4 p-4">
                    <p className="text-sm text-destructive">
                        {error ?? 'No se pudo cargar la solicitud.'}
                    </p>
                    <Button asChild variant="outline">
                        <Link href={requestsPage()}>
                            <ArrowLeft />
                            Volver a solicitudes
                        </Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title={`Solicitud ${request.code}`} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3">
                    <Button asChild variant="ghost" size="sm" className="w-fit">
                        <Link href={requestsPage()}>
                            <ArrowLeft />
                            Solicitudes
                        </Link>
                    </Button>

                    <PageHeader
                        title={request.code}
                        description={`Creada el ${formatDateTime(request.created_at)} · ${request.channel.name ?? 'Canal no definido'}`}
                    >
                        <Badge
                            variant={requestStatusBadgeVariant[request.status]}
                        >
                            {requestStatusLabels[request.status]}
                        </Badge>
                    </PageHeader>
                </div>

                <div className="flex flex-wrap gap-2">
                    {canManage &&
                        [
                            'pending_review',
                            'quoted',
                            'awaiting_customer',
                        ].includes(request.status) && (
                            <>
                                <Button
                                    type="button"
                                    onClick={() => runRequestAction('approve')}
                                    disabled={requestAction.processing}
                                >
                                    <CheckCircle2 />
                                    Aprobar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => runRequestAction('reject')}
                                    disabled={requestAction.processing}
                                >
                                    <XCircle />
                                    Rechazar
                                </Button>
                            </>
                        )}

                    {canManage && request.status === 'pending_review' && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                runRequestAction('needs_information')
                            }
                            disabled={requestAction.processing}
                        >
                            <FileText />
                            Solicitar información
                        </Button>
                    )}

                    {canSchedule &&
                        ['confirmed', 'scheduled'].includes(request.status) && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setEditingVisit(null);
                                    setScheduleOpen(true);
                                }}
                            >
                                <CalendarClock />
                                {request.status === 'confirmed'
                                    ? 'Programar visita'
                                    : 'Agregar visita'}
                            </Button>
                        )}

                    {canUpdateVisit && request.status === 'in_progress' && (
                        <Button
                            type="button"
                            onClick={() => runRequestAction('complete')}
                            disabled={requestAction.processing}
                        >
                            <CheckCircle2 />
                            Completar trabajo
                        </Button>
                    )}

                    {canManage && request.status === 'completed' && (
                        <Button
                            type="button"
                            onClick={() => runRequestAction('deliver')}
                            disabled={requestAction.processing}
                        >
                            <Send />
                            Marcar entregada
                        </Button>
                    )}

                    {(canManage || can('view own requests')) &&
                        !['cancelled', 'delivered'].includes(
                            request.status,
                        ) && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() =>
                                    setCancelTarget({ type: 'request' })
                                }
                                disabled={requestAction.processing}
                            >
                                <XCircle />
                                Cancelar solicitud
                            </Button>
                        )}
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Resumen</CardTitle>
                            <CardDescription>
                                Datos operativos de la solicitud.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <InfoRow
                                    icon={UserRound}
                                    label="Cliente"
                                    value={request.customer.name ?? '—'}
                                    hint={request.customer.phone ?? undefined}
                                />
                                <InfoRow
                                    icon={MapPin}
                                    label="Dirección"
                                    value={
                                        request.address?.address_line1 ??
                                        'Sin dirección registrada'
                                    }
                                    hint={request.address?.city ?? undefined}
                                />
                                <InfoRow
                                    icon={Clock}
                                    label="Modalidad"
                                    value={request.modality.name ?? '—'}
                                    hint={`Distancia: ${request.distance_km ?? '—'} km`}
                                />
                                <InfoRow
                                    icon={CalendarClock}
                                    label="Sucursal"
                                    value={
                                        request.branch?.name ?? 'Sin sucursal'
                                    }
                                />
                            </div>

                            {request.notes && (
                                <>
                                    <Separator />
                                    <div className="space-y-1">
                                        <p className="text-sm font-medium">
                                            Observaciones
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {request.notes}
                                        </p>
                                    </div>
                                </>
                            )}

                            <Separator />

                            <div className="space-y-2">
                                <p className="text-sm font-medium">
                                    Servicios solicitados
                                </p>
                                <div className="space-y-2">
                                    {request.items.map((item) => (
                                        <div
                                            key={item.id}
                                            className="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
                                        >
                                            <span>
                                                {item.name ??
                                                    'Servicio no disponible'}
                                            </span>
                                            <Badge variant="secondary">
                                                ×{item.quantity}
                                            </Badge>
                                        </div>
                                    ))}
                                    {request.items.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            Sin servicios registrados.
                                        </p>
                                    )}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Cotización</CardTitle>
                            <CardDescription>
                                Última versión generada por el motor de precios.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {request.latest_quotation ? (
                                <div className="space-y-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-sm text-muted-foreground">
                                            {request.latest_quotation.code}
                                        </span>
                                        <Badge variant="outline">
                                            v{request.latest_quotation.version}
                                        </Badge>
                                    </div>
                                    <p className="text-2xl font-semibold">
                                        {formatMoney(
                                            request.latest_quotation.total,
                                            request.latest_quotation.currency,
                                        )}
                                    </p>
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="text-muted-foreground">
                                            Estado
                                        </span>
                                        <span>
                                            {request.latest_quotation.status}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between text-sm">
                                        <span className="text-muted-foreground">
                                            Vigencia
                                        </span>
                                        <span>
                                            {formatDate(
                                                request.latest_quotation
                                                    .valid_until,
                                            )}
                                        </span>
                                    </div>
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Todavía no se generó una cotización.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Visitas</CardTitle>
                        <CardDescription>
                            Agenda y avance del trabajo en campo.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {request.visits.map((visit) => (
                            <div
                                key={visit.id}
                                className="flex flex-col gap-3 rounded-md border p-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">
                                            {formatDateTime(visit.scheduled_at)}
                                        </span>
                                        <Badge
                                            variant={
                                                visitStatusBadgeVariant[
                                                    visit.status
                                                ]
                                            }
                                        >
                                            {visitStatusLabels[visit.status]}
                                        </Badge>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {visit.technician ??
                                            'Sin técnico asignado'}
                                        {visit.address
                                            ? ` · ${visit.address}`
                                            : ''}
                                    </p>
                                </div>

                                <div className="flex flex-wrap gap-1">
                                    {canUpdateVisit &&
                                        visit.status === 'scheduled' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    runVisitAction(
                                                        visit.id,
                                                        'start',
                                                    )
                                                }
                                                disabled={
                                                    visitAction.processing
                                                }
                                            >
                                                <Play />
                                                Iniciar
                                            </Button>
                                        )}

                                    {canUpdateVisit &&
                                        visit.status === 'in_progress' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    runVisitAction(
                                                        visit.id,
                                                        'complete',
                                                    )
                                                }
                                                disabled={
                                                    visitAction.processing
                                                }
                                            >
                                                <CheckCircle2 />
                                                Completar
                                            </Button>
                                        )}

                                    {canSchedule &&
                                        ['scheduled', 'in_progress'].includes(
                                            visit.status,
                                        ) && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    setEditingVisit(visit);
                                                    setScheduleOpen(true);
                                                }}
                                            >
                                                <CalendarClock />
                                                Reprogramar
                                            </Button>
                                        )}

                                    {canSchedule &&
                                        ['scheduled', 'in_progress'].includes(
                                            visit.status,
                                        ) && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    setCancelTarget({
                                                        type: 'visit',
                                                        visitId: visit.id,
                                                    })
                                                }
                                                disabled={
                                                    visitAction.processing
                                                }
                                            >
                                                <XCircle />
                                                Cancelar visita
                                            </Button>
                                        )}
                                </div>
                            </div>
                        ))}

                        {request.visits.length === 0 && (
                            <p className="text-sm text-muted-foreground">
                                Todavía no hay visitas programadas.
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Historial de estados</CardTitle>
                        <CardDescription>
                            Trazabilidad de cada decisión sobre la solicitud.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ol className="space-y-4">
                            {request.status_history.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex gap-3 text-sm"
                                >
                                    <div className="mt-1 size-2 shrink-0 rounded-full bg-primary" />
                                    <div className="space-y-1">
                                        <p>
                                            <span className="font-medium">
                                                {statusLabel(entry.to_status)}
                                            </span>
                                            {entry.from_status && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    desde{' '}
                                                    {statusLabel(
                                                        entry.from_status,
                                                    )}
                                                </span>
                                            )}
                                        </p>
                                        {entry.note && (
                                            <p className="text-muted-foreground">
                                                {entry.note}
                                            </p>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {formatDateTime(entry.created_at)}
                                            {entry.changed_by
                                                ? ` · ${entry.changed_by}`
                                                : ''}
                                        </p>
                                    </div>
                                </li>
                            ))}
                            {request.status_history.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Sin movimientos registrados.
                                </p>
                            )}
                        </ol>
                    </CardContent>
                </Card>
            </div>

            {scheduleOpen && (
                <VisitDialog
                    requestId={request.id}
                    visit={editingVisit}
                    defaultAddress={
                        request.address?.address_line1 ??
                        request.customer.name ??
                        ''
                    }
                    onClose={() => {
                        setScheduleOpen(false);
                        setEditingVisit(null);
                    }}
                    onSaved={() => {
                        setScheduleOpen(false);
                        setEditingVisit(null);
                        reload();
                    }}
                />
            )}

            <ConfirmDialog
                open={cancelTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelTarget(null);
                    }
                }}
                title={
                    cancelTarget?.type === 'visit'
                        ? 'Cancelar visita'
                        : 'Cancelar solicitud'
                }
                description={
                    cancelTarget?.type === 'visit'
                        ? 'La visita quedará cancelada y liberará el horario del técnico.'
                        : 'La solicitud y sus visitas abiertas quedarán canceladas.'
                }
                confirmLabel="Cancelar"
                destructive
                processing={requestAction.processing || visitAction.processing}
                onConfirm={confirmCancel}
            />
        </>
    );
}

function InfoRow({
    icon: Icon,
    label,
    value,
    hint,
}: {
    icon: LucideIcon;
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="flex items-start gap-2">
            <Icon className="mt-0.5 size-4 text-muted-foreground" />
            <div>
                <p className="text-xs text-muted-foreground">{label}</p>
                <p className="text-sm font-medium">{value}</p>
                {hint && (
                    <p className="text-xs text-muted-foreground">{hint}</p>
                )}
            </div>
        </div>
    );
}

function statusLabel(status: string): string {
    return requestStatusLabels[status as ServiceRequestStatus] ?? status;
}

RequestShow.layout = {
    breadcrumbs: [
        {
            title: 'Solicitudes',
            href: requestsPage(),
        },
    ],
};
