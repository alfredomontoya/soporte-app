import { Head } from '@inertiajs/react';
import {
    Activity,
    BadgeCheck,
    Building2,
    CalendarClock,
    ClipboardList,
    FileText,
    TrendingUp,
    UserRoundCheck,
    Users,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes';
import type { DashboardProps, DashboardScope } from '@/types';

const scopeTitles: Record<DashboardScope, string> = {
    admin: 'Panel de administración',
    technician: 'Mi jornada',
    customer: 'Mi cuenta',
    guest: 'Panel',
};

const requestStatusLabels: Record<string, string> = {
    pending_review: 'Pendiente de revisión',
    needs_information: 'Falta información',
    quoted: 'Cotizada',
    awaiting_customer: 'Esperando al cliente',
    confirmed: 'Confirmada',
    scheduled: 'Programada',
    in_progress: 'En progreso',
    awaiting_approval: 'Esperando aprobación',
    completed: 'Completada',
    delivered: 'Entregada',
    cancelled: 'Cancelada',
};

const quotationStatusLabels: Record<string, string> = {
    draft: 'Borrador',
    sent: 'Enviada',
    accepted: 'Aceptada',
    rejected: 'Rechazada',
    expired: 'Vencida',
    superseded: 'Reemplazada',
};

function formatCurrency(value: number, currency = 'BOB'): string {
    return new Intl.NumberFormat('es-BO', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(value);
}

function StatCard({
    label,
    value,
    icon: Icon,
    hint,
}: {
    label: string;
    value: string | number;
    icon: LucideIcon;
    hint?: string;
}) {
    return (
        <Card className="gap-3 py-4">
            <CardContent className="flex items-start justify-between gap-3">
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">{label}</p>
                    <p className="text-2xl font-semibold tracking-tight">
                        {value}
                    </p>
                    {hint && (
                        <p className="text-xs text-muted-foreground">{hint}</p>
                    )}
                </div>
                <div className="rounded-md bg-muted p-2 text-muted-foreground">
                    <Icon className="size-4" />
                </div>
            </CardContent>
        </Card>
    );
}

export default function Dashboard({
    scope,
    stats,
    requestsByStatus,
    recentQuotations,
}: DashboardProps) {
    const isAdmin = scope === 'admin';
    const isTechnician = scope === 'technician';
    const totalRequests = requestsByStatus.reduce(
        (total, row) => total + row.total,
        0,
    );

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title={scopeTitles[scope] ?? 'Panel'}
                    description="Resumen operativo del sistema de soporte técnico."
                />

                {isAdmin && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <StatCard
                                label="Usuarios activos"
                                value={stats.active_users ?? 0}
                                hint={`${stats.users ?? 0} cuentas en total`}
                                icon={Users}
                            />
                            <StatCard
                                label="Clientes"
                                value={stats.customers ?? 0}
                                icon={UserRoundCheck}
                            />
                            <StatCard
                                label="Técnicos activos"
                                value={stats.technicians ?? 0}
                                icon={Wrench}
                            />
                            <StatCard
                                label="Sucursales activas"
                                value={stats.branches ?? 0}
                                icon={Building2}
                            />
                            <StatCard
                                label="Solicitudes abiertas"
                                value={stats.open_requests ?? 0}
                                icon={ClipboardList}
                            />
                            <StatCard
                                label="Cotizaciones pendientes"
                                value={stats.pending_quotations ?? 0}
                                icon={FileText}
                            />
                            <StatCard
                                label="Visitas programadas"
                                value={stats.scheduled_visits ?? 0}
                                icon={CalendarClock}
                            />
                            <StatCard
                                label="Total aceptado"
                                value={formatCurrency(
                                    stats.accepted_total ?? 0,
                                )}
                                icon={BadgeCheck}
                            />
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Card className="gap-4">
                                <CardHeader>
                                    <CardTitle>
                                        Solicitudes por estado
                                    </CardTitle>
                                    <CardDescription>
                                        Distribución actual de todas las
                                        solicitudes.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {requestsByStatus.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            Sin solicitudes registradas.
                                        </p>
                                    )}
                                    {requestsByStatus.map((row) => {
                                        const percent =
                                            totalRequests === 0
                                                ? 0
                                                : Math.round(
                                                      (row.total /
                                                          totalRequests) *
                                                          100,
                                                  );

                                        return (
                                            <div
                                                key={row.status}
                                                className="space-y-1"
                                            >
                                                <div className="flex items-center justify-between text-sm">
                                                    <span>
                                                        {requestStatusLabels[
                                                            row.status
                                                        ] ?? row.status}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {row.total} · {percent}%
                                                    </span>
                                                </div>
                                                <div className="h-2 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className="h-full rounded-full bg-primary"
                                                        style={{
                                                            width: `${percent}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </CardContent>
                            </Card>

                            <RecentQuotations
                                quotations={recentQuotations}
                                title="Cotizaciones recientes"
                                description="Últimos documentos generados en el sistema."
                            />
                        </div>
                    </>
                )}

                {isTechnician && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <StatCard
                                label="Visitas programadas"
                                value={stats.scheduled_visits ?? 0}
                                icon={CalendarClock}
                            />
                            <StatCard
                                label="En progreso"
                                value={stats.in_progress_visits ?? 0}
                                icon={Activity}
                            />
                            <StatCard
                                label="Completadas"
                                value={stats.completed_visits ?? 0}
                                icon={BadgeCheck}
                            />
                        </div>

                        <Card>
                            <CardContent className="flex flex-col items-start gap-2 py-6">
                                <p className="text-sm font-medium">
                                    Operaciones asignadas
                                </p>
                                <p className="max-w-xl text-sm text-muted-foreground">
                                    Su panel muestra únicamente la agenda, los
                                    servicios y los clientes que tenga
                                    asignados. Los módulos de administración no
                                    están disponibles para su rol.
                                </p>
                            </CardContent>
                        </Card>
                    </>
                )}

                {scope === 'customer' && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <StatCard
                                label="Solicitudes"
                                value={stats.requests ?? 0}
                                icon={ClipboardList}
                            />
                            <StatCard
                                label="Solicitudes abiertas"
                                value={stats.open_requests ?? 0}
                                icon={TrendingUp}
                            />
                            <StatCard
                                label="Cotizaciones"
                                value={stats.quotations ?? 0}
                                icon={FileText}
                            />
                            <StatCard
                                label="Cotizaciones pendientes"
                                value={stats.pending_quotations ?? 0}
                                icon={CalendarClock}
                            />
                        </div>

                        <RecentQuotations
                            quotations={recentQuotations}
                            title="Mis cotizaciones recientes"
                            description="Documentos emitidos a su nombre."
                        />
                    </>
                )}

                {scope === 'guest' && (
                    <Card>
                        <CardContent className="py-6 text-sm text-muted-foreground">
                            Inicie sesión para ver sus indicadores.
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

function RecentQuotations({
    quotations,
    title,
    description,
}: {
    quotations: DashboardProps['recentQuotations'];
    title: string;
    description: string;
}) {
    return (
        <Card className="gap-0 overflow-hidden py-0">
            <CardHeader className="gap-1 py-4">
                <CardTitle>{title}</CardTitle>
                <CardDescription>{description}</CardDescription>
            </CardHeader>

            {quotations.length === 0 ? (
                <EmptyState
                    icon={FileText}
                    title="Sin cotizaciones todavía"
                    description="Las cotizaciones generadas aparecerán aquí."
                />
            ) : (
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Código</TableHead>
                            <TableHead>Cliente</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead className="text-right">Total</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {quotations.map((quotation) => (
                            <TableRow key={quotation.id}>
                                <TableCell className="font-medium">
                                    {quotation.code}
                                </TableCell>
                                <TableCell>
                                    {quotation.customer ?? '—'}
                                </TableCell>
                                <TableCell>
                                    <Badge variant="secondary">
                                        {quotationStatusLabels[
                                            quotation.status
                                        ] ?? quotation.status}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-right">
                                    {formatCurrency(
                                        quotation.total,
                                        quotation.currency,
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            )}
        </Card>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
