import { Head, useHttp } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    DatabaseBackup,
    Download,
    HardDrive,
    History,
    Loader2,
    Pencil,
    Play,
    Plus,
    RotateCcw,
    Search,
    Trash2,
    XCircle,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyBackup,
    download as downloadBackup,
    index as backupsIndex,
    restore as restoreBackup,
    store as storeBackup,
    summary as backupsSummary,
} from '@/actions/App/Http/Controllers/Api/BackupController';
import { index as logsIndex } from '@/actions/App/Http/Controllers/Api/BackupLogController';
import {
    destroy as destroySchedule,
    index as schedulesIndex,
    store as storeSchedule,
    update as updateSchedule,
} from '@/actions/App/Http/Controllers/Api/BackupScheduleController';
import { ConfirmDialog } from '@/components/admin/confirm-dialog';
import { DataPagination } from '@/components/admin/data-pagination';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useApiList, useApiResource } from '@/hooks/use-api-list';
import { cn } from '@/lib/utils';
import { index as backupsPage } from '@/routes/admin/backups';
import type {
    BackupFrequency,
    BackupLogRecord,
    BackupRecord,
    BackupScheduleRecord,
    BackupStatus,
    BackupSummary,
} from '@/types';

type Tab = 'backups' | 'schedules' | 'logs';

type BackupScheduleFormData = {
    frequency: BackupFrequency;
    time: string;
    retention_days: number;
    is_active: boolean;
};

const tabs: { value: Tab; label: string; icon: LucideIcon }[] = [
    { value: 'backups', label: 'Respaldos', icon: DatabaseBackup },
    { value: 'schedules', label: 'Programación', icon: CalendarClock },
    { value: 'logs', label: 'Historial', icon: History },
];

const statusLabels: Record<BackupStatus, string> = {
    running: 'En ejecución',
    completed: 'Completado',
    failed: 'Fallido',
};

function statusVariant(
    status: BackupStatus,
): 'default' | 'secondary' | 'destructive' {
    if (status === 'completed') {
        return 'default';
    }

    return status === 'failed' ? 'destructive' : 'secondary';
}

function formatBytes(bytes: number | null): string {
    if (bytes === null) {
        return '—';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1024;
    let index = 0;

    while (value >= 1024 && index < units.length - 1) {
        value /= 1024;
        index += 1;
    }

    return `${value.toFixed(1)} ${units[index]}`;
}

function formatDate(value: string | null): string {
    if (value === null) {
        return '—';
    }

    return new Date(value).toLocaleString('es-BO', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

export default function BackupsIndex() {
    const [tab, setTab] = useState<Tab>('backups');
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [status, setStatus] = useState('all');
    const [page, setPage] = useState(1);
    const [creating, setCreating] = useState(false);
    const [restoring, setRestoring] = useState<BackupRecord | null>(null);
    const [deleting, setDeleting] = useState<BackupRecord | null>(null);
    const [scheduleFormOpen, setScheduleFormOpen] = useState(false);
    const [editingSchedule, setEditingSchedule] =
        useState<BackupScheduleRecord | null>(null);
    const [deletingSchedule, setDeletingSchedule] =
        useState<BackupScheduleRecord | null>(null);
    const [logPage, setLogPage] = useState(1);
    const [logStatus, setLogStatus] = useState('all');
    const [logAction, setLogAction] = useState('all');

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error, reload } = useApiList<BackupRecord>(
        backupsIndex.url(),
        {
            search: searchTerm,
            status: status === 'all' ? undefined : status,
            page,
        },
    );

    const { data: summary, reload: reloadSummary } =
        useApiResource<BackupSummary>(backupsSummary.url());

    const {
        data: schedules,
        loading: schedulesLoading,
        error: schedulesError,
        reload: reloadSchedules,
    } = useApiResource<BackupScheduleRecord[]>(schedulesIndex.url());

    const {
        data: logs,
        loading: logsLoading,
        error: logsError,
        reload: reloadLogs,
    } = useApiList<BackupLogRecord>(logsIndex.url(), {
        status: logStatus === 'all' ? undefined : logStatus,
        action: logAction === 'all' ? undefined : logAction,
        page: logPage,
    });

    const backupAction = useHttp<Record<string, never>, BackupRecord>();
    const restoreAction = useHttp<Record<string, never>, { message: string }>();
    const deleteAction = useHttp<Record<string, never>, null>();
    const toggleAction = useHttp<{ is_active: boolean }, BackupScheduleRecord>({
        is_active: true,
    });

    const rows = data?.data ?? [];
    const scheduleRows = schedules ?? [];
    const logRows = logs?.data ?? [];

    const refreshAll = () => {
        reload();
        reloadSummary();
        reloadLogs();
    };

    const createBackup = () => {
        setCreating(true);

        void backupAction.post(storeBackup.url(), {
            onSuccess: () => {
                toast.success('Respaldo creado correctamente.');
                refreshAll();
            },
            onError: (errors) =>
                toast.error(
                    typeof errors.backup === 'string' && errors.backup !== ''
                        ? errors.backup
                        : 'No se pudo crear el respaldo. Revise la ruta de mysqldump.',
                ),
            onFinish: () => setCreating(false),
        });
    };

    const confirmRestore = () => {
        if (restoring === null) {
            return;
        }

        void restoreAction.post(restoreBackup.url(restoring.id), {
            onSuccess: (response) => {
                toast.success(
                    response.message ?? 'Respaldo restaurado correctamente.',
                );
                setRestoring(null);
                refreshAll();
                reloadSchedules();
            },
            onError: (errors) =>
                toast.error(
                    typeof errors.backup === 'string' && errors.backup !== ''
                        ? errors.backup
                        : 'No se pudo restaurar el respaldo.',
                ),
        });
    };

    const confirmDelete = () => {
        if (deleting === null) {
            return;
        }

        void deleteAction.delete(destroyBackup.url(deleting.id), {
            onSuccess: () => {
                toast.success('Respaldo eliminado.');
                setDeleting(null);
                refreshAll();
            },
            onError: () => toast.error('No se pudo eliminar el respaldo.'),
        });
    };

    const confirmDeleteSchedule = () => {
        if (deletingSchedule === null) {
            return;
        }

        void deleteAction.delete(destroySchedule.url(deletingSchedule.id), {
            onSuccess: () => {
                toast.success('Programación eliminada.');
                setDeletingSchedule(null);
                reloadSchedules();
                reloadSummary();
            },
            onError: () => toast.error('No se pudo eliminar la programación.'),
        });
    };

    const toggleSchedule = (schedule: BackupScheduleRecord) => {
        toggleAction.transform(() => ({ is_active: !schedule.is_active }));

        void toggleAction
            .patch(updateSchedule.url(schedule.id), {
                onSuccess: () => {
                    toast.success(
                        schedule.is_active
                            ? 'Programación desactivada.'
                            : 'Programación activada.',
                    );
                    reloadSchedules();
                    reloadSummary();
                },
                onError: () =>
                    toast.error('No se pudo actualizar la programación.'),
            })
            .catch(() => undefined);
    };

    return (
        <>
            <Head title="Respaldos" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Respaldos"
                    description="Genere, descargue y restaure copias de seguridad de la base de datos."
                >
                    <Button
                        type="button"
                        onClick={createBackup}
                        disabled={creating}
                    >
                        {creating ? (
                            <Loader2 className="animate-spin" />
                        ) : (
                            <Plus />
                        )}
                        {creating ? 'Generando…' : 'Nuevo respaldo'}
                    </Button>
                </PageHeader>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <SummaryCard
                        icon={DatabaseBackup}
                        label="Respaldos"
                        value={String(summary?.total ?? 0)}
                        hint={`${summary?.completed ?? 0} completados`}
                    />
                    <SummaryCard
                        icon={CheckCircle2}
                        label="Disponibles"
                        value={String(summary?.completed ?? 0)}
                        hint={`Último: ${formatDate(summary?.last_backup_at ?? null)}`}
                    />
                    <SummaryCard
                        icon={XCircle}
                        label="Fallidos"
                        value={String(summary?.failed ?? 0)}
                        hint={`${summary?.running ?? 0} en ejecución`}
                    />
                    <SummaryCard
                        icon={HardDrive}
                        label="Espacio usado"
                        value={formatBytes(summary?.total_size_bytes ?? 0)}
                        hint={`Retención: ${summary?.retention_days ?? 30} días`}
                    />
                </div>

                <div
                    className="flex w-fit flex-wrap items-center gap-1 rounded-lg border bg-muted/40 p-1"
                    role="tablist"
                    aria-label="Secciones de respaldos"
                >
                    {tabs.map((item) => {
                        const Icon = item.icon;

                        return (
                            <button
                                key={item.value}
                                type="button"
                                role="tab"
                                aria-selected={tab === item.value}
                                className={cn(
                                    'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-colors',
                                    tab === item.value
                                        ? 'bg-background text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                                onClick={() => setTab(item.value)}
                            >
                                <Icon className="size-4" />
                                {item.label}
                            </button>
                        );
                    })}
                </div>

                {tab === 'backups' && (
                    <Card className="gap-0 overflow-hidden py-0">
                        <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                            <div className="relative w-full sm:max-w-xs">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Buscar por archivo"
                                    className="pl-9"
                                    aria-label="Buscar respaldos"
                                />
                            </div>
                            <Select
                                value={status}
                                onValueChange={(value) => {
                                    setStatus(value);
                                    setPage(1);
                                }}
                            >
                                <SelectTrigger
                                    className="w-full sm:w-44"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue placeholder="Estado" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="completed">
                                        Completados
                                    </SelectItem>
                                    <SelectItem value="running">
                                        En ejecución
                                    </SelectItem>
                                    <SelectItem value="failed">
                                        Fallidos
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {error && (
                            <p className="p-4 text-sm text-destructive">
                                {error}
                            </p>
                        )}

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Archivo</TableHead>
                                    <TableHead>Tamaño</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Creado por</TableHead>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {loading &&
                                    Array.from({ length: 4 }).map(
                                        (_, index) => (
                                            <TableRow key={`skeleton-${index}`}>
                                                <TableCell colSpan={6}>
                                                    <Skeleton className="h-8 w-full" />
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}

                                {!loading &&
                                    rows.map((record) => (
                                        <TableRow key={record.id}>
                                            <TableCell>
                                                <div className="flex flex-col">
                                                    <span className="font-medium">
                                                        {record.filename}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {record.disk}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {formatBytes(record.size_bytes)}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={statusVariant(
                                                        record.status,
                                                    )}
                                                >
                                                    {record.status ===
                                                        'running' && (
                                                        <Loader2 className="animate-spin" />
                                                    )}
                                                    {
                                                        statusLabels[
                                                            record.status
                                                        ]
                                                    }
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                {record.creator?.name ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    record.finished_at ??
                                                        record.created_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        asChild
                                                        variant="ghost"
                                                        size="icon"
                                                    >
                                                        <a
                                                            href={downloadBackup.url(
                                                                record.id,
                                                            )}
                                                            aria-label={`Descargar ${record.filename}`}
                                                        >
                                                            <Download />
                                                        </a>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Restaurar ${record.filename}`}
                                                        disabled={
                                                            !record.can_restore
                                                        }
                                                        onClick={() =>
                                                            setRestoring(record)
                                                        }
                                                    >
                                                        <RotateCcw />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Eliminar ${record.filename}`}
                                                        onClick={() =>
                                                            setDeleting(record)
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                            </TableBody>
                        </Table>

                        {!loading && rows.length === 0 && !error && (
                            <EmptyState
                                icon={DatabaseBackup}
                                title="No hay respaldos"
                                description="Genere el primer respaldo manual o configure una programación automática."
                            />
                        )}

                        <DataPagination
                            meta={data?.meta ?? null}
                            onPageChange={setPage}
                            disabled={loading}
                        />
                    </Card>
                )}

                {tab === 'schedules' && (
                    <Card className="gap-0 overflow-hidden py-0">
                        <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="text-sm font-medium">
                                    Respaldos automáticos
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Semanal se ejecuta los lunes; mensual, el
                                    primer día del mes.
                                </p>
                            </div>
                            <Button
                                type="button"
                                onClick={() => {
                                    setEditingSchedule(null);
                                    setScheduleFormOpen(true);
                                }}
                            >
                                <Plus />
                                Nueva programación
                            </Button>
                        </div>

                        {schedulesError && (
                            <p className="p-4 text-sm text-destructive">
                                {schedulesError}
                            </p>
                        )}

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Frecuencia</TableHead>
                                    <TableHead>Hora</TableHead>
                                    <TableHead>Retención</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Última ejecución</TableHead>
                                    <TableHead>Próxima ejecución</TableHead>
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {schedulesLoading &&
                                    Array.from({ length: 3 }).map(
                                        (_, index) => (
                                            <TableRow
                                                key={`schedule-skeleton-${index}`}
                                            >
                                                <TableCell colSpan={7}>
                                                    <Skeleton className="h-8 w-full" />
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}

                                {!schedulesLoading &&
                                    scheduleRows.map((schedule) => (
                                        <TableRow key={schedule.id}>
                                            <TableCell>
                                                <div className="flex flex-col">
                                                    <span className="font-medium">
                                                        {
                                                            schedule.frequency_label
                                                        }
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {
                                                            schedule.frequency_description
                                                        }
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {schedule.time}
                                            </TableCell>
                                            <TableCell>
                                                {schedule.retention_days} días
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        schedule.is_active
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                >
                                                    {schedule.is_active
                                                        ? 'Activa'
                                                        : 'Inactiva'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    schedule.last_run_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {schedule.is_active
                                                    ? formatDate(
                                                          schedule.next_run_at,
                                                      )
                                                    : '—'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={
                                                            schedule.is_active
                                                                ? 'Desactivar programación'
                                                                : 'Activar programación'
                                                        }
                                                        disabled={
                                                            toggleAction.processing
                                                        }
                                                        onClick={() =>
                                                            toggleSchedule(
                                                                schedule,
                                                            )
                                                        }
                                                    >
                                                        {schedule.is_active ? (
                                                            <XCircle />
                                                        ) : (
                                                            <Play />
                                                        )}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Editar programación"
                                                        onClick={() => {
                                                            setEditingSchedule(
                                                                schedule,
                                                            );
                                                            setScheduleFormOpen(
                                                                true,
                                                            );
                                                        }}
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Eliminar programación"
                                                        onClick={() =>
                                                            setDeletingSchedule(
                                                                schedule,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                            </TableBody>
                        </Table>

                        {!schedulesLoading &&
                            scheduleRows.length === 0 &&
                            !schedulesError && (
                                <EmptyState
                                    icon={CalendarClock}
                                    title="Sin programación automática"
                                    description="Cree una programación diaria, semanal o mensual."
                                />
                            )}
                    </Card>
                )}

                {tab === 'logs' && (
                    <Card className="gap-0 overflow-hidden py-0">
                        <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                            <Select
                                value={logAction}
                                onValueChange={(value) => {
                                    setLogAction(value);
                                    setLogPage(1);
                                }}
                            >
                                <SelectTrigger
                                    className="w-full sm:w-52"
                                    aria-label="Filtrar por acción"
                                >
                                    <SelectValue placeholder="Acción" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todas las acciones
                                    </SelectItem>
                                    <SelectItem value="create">
                                        Creación
                                    </SelectItem>
                                    <SelectItem value="restore">
                                        Restauración
                                    </SelectItem>
                                    <SelectItem value="delete">
                                        Eliminación
                                    </SelectItem>
                                    <SelectItem value="prune">
                                        Limpieza por retención
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Select
                                value={logStatus}
                                onValueChange={(value) => {
                                    setLogStatus(value);
                                    setLogPage(1);
                                }}
                            >
                                <SelectTrigger
                                    className="w-full sm:w-44"
                                    aria-label="Filtrar por estado"
                                >
                                    <SelectValue placeholder="Estado" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los estados
                                    </SelectItem>
                                    <SelectItem value="completed">
                                        Completados
                                    </SelectItem>
                                    <SelectItem value="running">
                                        En ejecución
                                    </SelectItem>
                                    <SelectItem value="failed">
                                        Fallidos
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {logsError && (
                            <p className="p-4 text-sm text-destructive">
                                {logsError}
                            </p>
                        )}

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead>Acción</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Respaldo</TableHead>
                                    <TableHead>Ejecutado por</TableHead>
                                    <TableHead>Mensaje</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {logsLoading &&
                                    Array.from({ length: 5 }).map(
                                        (_, index) => (
                                            <TableRow
                                                key={`log-skeleton-${index}`}
                                            >
                                                <TableCell colSpan={6}>
                                                    <Skeleton className="h-8 w-full" />
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )}

                                {!logsLoading &&
                                    logRows.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    log.executed_at ??
                                                        log.created_at,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {log.action_label}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={statusVariant(
                                                        log.status,
                                                    )}
                                                >
                                                    {statusLabels[log.status]}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="max-w-56 truncate">
                                                {log.record?.filename ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {log.executor?.name ??
                                                    'Sistema'}
                                            </TableCell>
                                            <TableCell className="max-w-80 text-muted-foreground">
                                                {log.message ?? '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                            </TableBody>
                        </Table>

                        {!logsLoading && logRows.length === 0 && !logsError && (
                            <EmptyState
                                icon={History}
                                title="Sin actividad registrada"
                                description="Las operaciones de respaldo aparecerán aquí."
                            />
                        )}

                        <DataPagination
                            meta={logs?.meta ?? null}
                            onPageChange={setLogPage}
                            disabled={logsLoading}
                        />
                    </Card>
                )}
            </div>

            {scheduleFormOpen && (
                <ScheduleFormDialog
                    schedule={editingSchedule}
                    onClose={() => setScheduleFormOpen(false)}
                    onSaved={() => {
                        setScheduleFormOpen(false);
                        reloadSchedules();
                        reloadSummary();
                    }}
                />
            )}

            <ConfirmDialog
                open={restoring !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRestoring(null);
                    }
                }}
                title="Restaurar respaldo"
                description={`Se reemplazará la base de datos actual con ${restoring?.filename ?? 'el respaldo seleccionado'}. Esta acción no se puede deshacer y puede cerrar las sesiones activas.`}
                confirmLabel="Restaurar"
                destructive
                processing={restoreAction.processing}
                onConfirm={confirmRestore}
            />

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleting(null);
                    }
                }}
                title="Eliminar respaldo"
                description={`El archivo ${deleting?.filename ?? ''} se borrará del disco. El historial conservará el registro de la eliminación.`}
                confirmLabel="Eliminar"
                destructive
                processing={deleteAction.processing}
                onConfirm={confirmDelete}
            />

            <ConfirmDialog
                open={deletingSchedule !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeletingSchedule(null);
                    }
                }}
                title="Eliminar programación"
                description="Los respaldos ya generados se conservarán; solo se detendrán las ejecuciones futuras."
                confirmLabel="Eliminar"
                destructive
                processing={deleteAction.processing}
                onConfirm={confirmDeleteSchedule}
            />
        </>
    );
}

function SummaryCard({
    icon: Icon,
    label,
    value,
    hint,
}: {
    icon: LucideIcon;
    label: string;
    value: string;
    hint: string;
}) {
    return (
        <Card className="flex-row items-center gap-3 p-4">
            <div className="rounded-full bg-muted p-2 text-muted-foreground">
                <Icon className="size-5" />
            </div>
            <div className="min-w-0">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p className="truncate text-lg font-semibold">{value}</p>
                <p className="truncate text-xs text-muted-foreground">{hint}</p>
            </div>
        </Card>
    );
}

function ScheduleFormDialog({
    schedule,
    onClose,
    onSaved,
}: {
    schedule: BackupScheduleRecord | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const form = useHttp<BackupScheduleFormData, BackupScheduleRecord>(() => ({
        frequency: schedule?.frequency ?? 'daily',
        time: schedule?.time ?? '02:00',
        retention_days: schedule?.retention_days ?? 30,
        is_active: schedule?.is_active ?? true,
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            onSuccess: () => {
                toast.success(
                    schedule
                        ? 'Programación actualizada.'
                        : 'Programación creada.',
                );
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        };

        if (schedule) {
            void form.patch(updateSchedule.url(schedule.id), options);
        } else {
            void form.post(storeSchedule.url(), options);
        }
    };

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {schedule
                            ? 'Editar programación'
                            : 'Nueva programación'}
                    </DialogTitle>
                    <DialogDescription>
                        Los respaldos automáticos se ejecutan con el
                        planificador de Laravel.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="schedule-frequency">Frecuencia</Label>
                        <Select
                            value={form.data.frequency}
                            onValueChange={(value) =>
                                form.setData(
                                    'frequency',
                                    value as BackupFrequency,
                                )
                            }
                        >
                            <SelectTrigger
                                id="schedule-frequency"
                                className="w-full"
                            >
                                <SelectValue placeholder="Seleccione una frecuencia" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="daily">Diario</SelectItem>
                                <SelectItem value="weekly">Semanal</SelectItem>
                                <SelectItem value="monthly">Mensual</SelectItem>
                            </SelectContent>
                        </Select>
                        <p className="text-xs text-muted-foreground">
                            Semanal se ejecuta los lunes; mensual, el primer día
                            del mes.
                        </p>
                        <InputError message={form.errors.frequency} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="schedule-time">Hora</Label>
                            <Input
                                id="schedule-time"
                                type="time"
                                value={form.data.time}
                                onChange={(event) =>
                                    form.setData('time', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.time)}
                            />
                            <InputError message={form.errors.time} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="schedule-retention">
                                Retención (días)
                            </Label>
                            <Input
                                id="schedule-retention"
                                type="number"
                                min={1}
                                max={3650}
                                value={form.data.retention_days}
                                onChange={(event) =>
                                    form.setData(
                                        'retention_days',
                                        Number(event.target.value),
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.retention_days,
                                )}
                            />
                            <InputError message={form.errors.retention_days} />
                        </div>
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        Programación activa
                    </label>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Guardando…' : 'Guardar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

BackupsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Respaldos',
            href: backupsPage(),
        },
    ],
};
