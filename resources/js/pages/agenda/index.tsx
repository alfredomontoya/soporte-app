import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Eye,
    Play,
    Search,
    XCircle,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    changeStatus as changeVisitStatus,
    index as visitsApi,
    technicians as techniciansApi,
} from '@/actions/App/Http/Controllers/Api/VisitController';
import { ConfirmDialog } from '@/components/admin/confirm-dialog';
import { DataPagination } from '@/components/admin/data-pagination';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import { VisitDialog } from '@/components/scheduling/visit-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useApiList, useApiResource } from '@/hooks/use-api-list';
import { formatTime } from '@/lib/format';
import { index as agendaPage } from '@/routes/agenda';
import { show as requestShowPage } from '@/routes/requests';
import type { AdminTechnician, ServiceVisitRecord, VisitAction } from '@/types';
import { visitStatusBadgeVariant, visitStatusLabels } from '@/types/support';

type VisitActionForm = {
    action: string;
    note: string;
};

const dayFormatter = new Intl.DateTimeFormat('es-BO', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

function toDateKey(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function shiftDate(date: Date, days: number): Date {
    const next = new Date(date);
    next.setDate(next.getDate() + days);

    return next;
}

export default function AgendaIndex() {
    const { auth } = usePage().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const [day, setDay] = useState(() => new Date());
    const [status, setStatus] = useState('all');
    const [technician, setTechnician] = useState('all');
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [page, setPage] = useState(1);

    const [rescheduling, setRescheduling] = useState<ServiceVisitRecord | null>(
        null,
    );
    const [cancelling, setCancelling] = useState<ServiceVisitRecord | null>(
        null,
    );

    const canManage = can('manage requests');
    const canSchedule = canManage || can('schedule visits');
    const canUpdateVisit = canManage || can('update job status');

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const dateKey = toDateKey(day);

    const { data, loading, error, reload } = useApiList<ServiceVisitRecord>(
        visitsApi.url(),
        {
            from: dateKey,
            to: dateKey,
            status: status === 'all' ? undefined : status,
            technician_id: technician === 'all' ? undefined : technician,
            search: searchTerm,
            page,
        },
    );

    const technicians = useApiResource<AdminTechnician[]>(techniciansApi.url());

    const action = useHttp<VisitActionForm, ServiceVisitRecord>({
        action: '',
        note: '',
    });

    const rows = data?.data ?? [];
    const scheduledCount = rows.filter(
        (visit) => visit.status === 'scheduled',
    ).length;
    const inProgressCount = rows.filter(
        (visit) => visit.status === 'in_progress',
    ).length;
    const completedCount = rows.filter(
        (visit) => visit.status === 'completed',
    ).length;

    const runAction = (visitId: number, actionName: VisitAction) => {
        action.setData({ action: actionName, note: '' });

        void action.post(changeVisitStatus.url(visitId), {
            onSuccess: () => {
                toast.success(
                    actionName === 'start'
                        ? 'Visita iniciada.'
                        : 'Visita completada.',
                );
                reload();
            },
            onError: () => toast.error('No se pudo actualizar la visita.'),
        });
    };

    const confirmCancel = () => {
        if (cancelling === null) {
            return;
        }

        action.setData({ action: 'cancel', note: '' });

        void action.post(changeVisitStatus.url(cancelling.id), {
            onSuccess: () => {
                toast.success('Visita cancelada.');
                setCancelling(null);
                reload();
            },
            onError: () => toast.error('No se pudo cancelar la visita.'),
        });
    };

    return (
        <>
            <Head title="Agenda" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Agenda de visitas"
                    description="Programación, seguimiento y control de las visitas técnicas."
                >
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() => {
                                setDay((current) => shiftDate(current, -1));
                                setPage(1);
                            }}
                            aria-label="Día anterior"
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setDay(new Date());
                                setPage(1);
                            }}
                        >
                            Hoy
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            onClick={() => {
                                setDay((current) => shiftDate(current, 1));
                                setPage(1);
                            }}
                            aria-label="Día siguiente"
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </PageHeader>

                <div className="flex flex-col gap-1">
                    <p className="text-sm font-medium capitalize">
                        {dayFormatter.format(day)}
                    </p>
                    <Input
                        type="date"
                        value={dateKey}
                        onChange={(event) => {
                            const [year, month, dayOfMonth] = event.target.value
                                .split('-')
                                .map(Number);

                            if (year && month && dayOfMonth) {
                                setDay(new Date(year, month - 1, dayOfMonth));
                                setPage(1);
                            }
                        }}
                        className="w-full sm:w-48"
                        aria-label="Seleccionar fecha"
                    />
                </div>

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <SummaryCard
                        icon={CalendarDays}
                        label="Visitas del día"
                        value={data?.meta.total ?? 0}
                    />
                    <SummaryCard
                        icon={Clock}
                        label="Programadas"
                        value={scheduledCount}
                    />
                    <SummaryCard
                        icon={Play}
                        label="En progreso"
                        value={inProgressCount}
                    />
                    <SummaryCard
                        icon={CheckCircle2}
                        label="Completadas"
                        value={completedCount}
                    />
                </div>

                <Card className="gap-0 overflow-hidden py-0">
                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:flex-wrap sm:items-center">
                        <div className="relative w-full sm:max-w-xs">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Buscar por código o cliente"
                                className="pl-9"
                                aria-label="Buscar visitas"
                            />
                        </div>
                        <Select
                            value={status}
                            onValueChange={(value) => {
                                setStatus(value);
                                setPage(1);
                            }}
                        >
                            <SelectTrigger className="w-full sm:w-48">
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estados
                                </SelectItem>
                                {Object.entries(visitStatusLabels).map(
                                    ([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ),
                                )}
                            </SelectContent>
                        </Select>
                        {canSchedule && (
                            <Select
                                value={technician}
                                onValueChange={(value) => {
                                    setTechnician(value);
                                    setPage(1);
                                }}
                            >
                                <SelectTrigger className="w-full sm:w-56">
                                    <SelectValue placeholder="Técnico" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los técnicos
                                    </SelectItem>
                                    {(technicians.data ?? []).map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={String(item.id)}
                                        >
                                            {item.name ?? `Técnico #${item.id}`}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                    </div>

                    {error && (
                        <p className="p-4 text-sm text-destructive">{error}</p>
                    )}

                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Hora</TableHead>
                                <TableHead>Solicitud</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Técnico</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Dirección</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {loading &&
                                Array.from({ length: 5 }).map((_, index) => (
                                    <TableRow key={`skeleton-${index}`}>
                                        <TableCell colSpan={7}>
                                            <Skeleton className="h-8 w-full" />
                                        </TableCell>
                                    </TableRow>
                                ))}

                            {!loading &&
                                rows.map((visit) => (
                                    <TableRow key={visit.id}>
                                        <TableCell className="font-medium whitespace-nowrap">
                                            {formatTime(visit.scheduled_at)}
                                        </TableCell>
                                        <TableCell>
                                            {visit.request.id ? (
                                                <Link
                                                    href={requestShowPage.url(
                                                        visit.request.id,
                                                    )}
                                                    className="font-medium hover:underline"
                                                >
                                                    {visit.request.code}
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {visit.request.customer ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span>
                                                    {visit.technician?.name ??
                                                        'Sin asignar'}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {visit.technician?.phone ??
                                                        '—'}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    visitStatusBadgeVariant[
                                                        visit.status
                                                    ]
                                                }
                                            >
                                                {
                                                    visitStatusLabels[
                                                        visit.status
                                                    ]
                                                }
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="max-w-56 truncate text-sm text-muted-foreground">
                                            {visit.address ??
                                                visit.request.address ??
                                                '—'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex flex-wrap justify-end gap-1">
                                                {canUpdateVisit &&
                                                    visit.status ===
                                                        'scheduled' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() =>
                                                                runAction(
                                                                    visit.id,
                                                                    'start',
                                                                )
                                                            }
                                                            disabled={
                                                                action.processing
                                                            }
                                                        >
                                                            <Play />
                                                            Iniciar
                                                        </Button>
                                                    )}

                                                {canUpdateVisit &&
                                                    visit.status ===
                                                        'in_progress' && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() =>
                                                                runAction(
                                                                    visit.id,
                                                                    'complete',
                                                                )
                                                            }
                                                            disabled={
                                                                action.processing
                                                            }
                                                        >
                                                            <CheckCircle2 />
                                                            Completar
                                                        </Button>
                                                    )}

                                                {canSchedule &&
                                                    [
                                                        'scheduled',
                                                        'in_progress',
                                                    ].includes(
                                                        visit.status,
                                                    ) && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                setRescheduling(
                                                                    visit,
                                                                )
                                                            }
                                                        >
                                                            Reprogramar
                                                        </Button>
                                                    )}

                                                {canSchedule &&
                                                    [
                                                        'scheduled',
                                                        'in_progress',
                                                    ].includes(
                                                        visit.status,
                                                    ) && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() =>
                                                                setCancelling(
                                                                    visit,
                                                                )
                                                            }
                                                            disabled={
                                                                action.processing
                                                            }
                                                        >
                                                            <XCircle />
                                                            Cancelar
                                                        </Button>
                                                    )}

                                                {visit.request.id && (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="ghost"
                                                    >
                                                        <Link
                                                            href={requestShowPage.url(
                                                                visit.request
                                                                    .id,
                                                            )}
                                                        >
                                                            <Eye />
                                                            Ver
                                                        </Link>
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                        </TableBody>
                    </Table>

                    {!loading && rows.length === 0 && !error && (
                        <EmptyState
                            icon={CalendarDays}
                            title="No hay visitas para este día"
                            description="Cambie la fecha o ajuste los filtros para ver otras visitas."
                        />
                    )}

                    <DataPagination
                        meta={data?.meta ?? null}
                        onPageChange={setPage}
                        disabled={loading}
                    />
                </Card>
            </div>

            {rescheduling !== null && (
                <VisitDialog
                    requestId={rescheduling.service_request_id}
                    visit={rescheduling}
                    defaultAddress={
                        rescheduling.address ??
                        rescheduling.request.address ??
                        ''
                    }
                    onClose={() => setRescheduling(null)}
                    onSaved={() => {
                        setRescheduling(null);
                        reload();
                    }}
                />
            )}

            <ConfirmDialog
                open={cancelling !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCancelling(null);
                    }
                }}
                title="Cancelar visita"
                description="La visita quedará cancelada y liberará el horario del técnico."
                confirmLabel="Cancelar visita"
                destructive
                processing={action.processing}
                onConfirm={confirmCancel}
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

AgendaIndex.layout = {
    breadcrumbs: [
        {
            title: 'Agenda',
            href: agendaPage(),
        },
    ],
};
