import { Head, useHttp } from '@inertiajs/react';
import {
    CalendarClock,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserRound,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyTechnician,
    index as techniciansIndex,
    store as storeTechnician,
    update as updateTechnician,
} from '@/actions/App/Http/Controllers/Api/TechnicianController';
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
import { Textarea } from '@/components/ui/textarea';
import { useApiList, useApiResource } from '@/hooks/use-api-list';
import { index as techniciansPage } from '@/routes/admin/technicians';
import { categories as categoriesUrl } from '@/actions/App/Http/Controllers/Api/CatalogController';
import type { AdminTechnician, ServiceCategoryOption } from '@/types';

const dayLabels = [
    'Domingo',
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
];

type AvailabilityForm = {
    day_of_week: number;
    start_time: string;
    end_time: string;
    is_available: boolean;
};

type TechnicianFormData = {
    name: string;
    email: string;
    phone: string;
    password: string;
    password_confirmation: string;
    is_active: boolean;
    max_daily_visits: string;
    notes: string;
    specialty_ids: number[];
    availability: AvailabilityForm[];
};

const emptySlot = (): AvailabilityForm => ({
    day_of_week: 1,
    start_time: '08:00',
    end_time: '12:00',
    is_available: true,
});

export default function TechniciansIndex() {
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [status, setStatus] = useState('all');
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<AdminTechnician | null>(null);
    const [deactivating, setDeactivating] = useState<AdminTechnician | null>(
        null,
    );

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error, reload } = useApiList<AdminTechnician>(
        techniciansIndex.url(),
        {
            search: searchTerm,
            status: status === 'all' ? undefined : status,
            page,
        },
    );

    const action = useHttp<{ page: number }, AdminTechnician>({ page: 1 });

    const confirmDeactivate = () => {
        if (deactivating === null) {
            return;
        }

        void action.delete(destroyTechnician.url(deactivating.id), {
            onSuccess: () => {
                toast.success('Técnico desactivado.');
                setDeactivating(null);
                reload();
            },
            onError: () => toast.error('No se pudo desactivar el técnico.'),
        });
    };

    const rows = data?.data ?? [];

    return (
        <>
            <Head title="Técnicos" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Técnicos"
                    description="Cuentas, especialidades y disponibilidad del personal de campo."
                >
                    <Button
                        type="button"
                        onClick={() => {
                            setEditing(null);
                            setFormOpen(true);
                        }}
                    >
                        <Plus />
                        Nuevo técnico
                    </Button>
                </PageHeader>

                <Card className="gap-0 overflow-hidden py-0">
                    <div className="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center">
                        <div className="relative w-full sm:max-w-xs">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Buscar por nombre, correo o teléfono"
                                className="pl-9"
                                aria-label="Buscar técnicos"
                            />
                        </div>
                        <Select
                            value={status}
                            onValueChange={(value) => {
                                setStatus(value);
                                setPage(1);
                            }}
                        >
                            <SelectTrigger className="w-full sm:w-40">
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="active">Activos</SelectItem>
                                <SelectItem value="inactive">
                                    Inactivos
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    {error && (
                        <p className="p-4 text-sm text-destructive">{error}</p>
                    )}

                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Técnico</TableHead>
                                <TableHead>Especialidades</TableHead>
                                <TableHead>Disponibilidad</TableHead>
                                <TableHead>Visitas/día</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {loading &&
                                Array.from({ length: 5 }).map((_, index) => (
                                    <TableRow key={`skeleton-${index}`}>
                                        <TableCell colSpan={6}>
                                            <Skeleton className="h-8 w-full" />
                                        </TableCell>
                                    </TableRow>
                                ))}

                            {!loading &&
                                rows.map((technician) => (
                                    <TableRow key={technician.id}>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span className="font-medium">
                                                    {technician.name ??
                                                        'Sin nombre'}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {technician.email ?? '—'}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                {technician.specialties
                                                    .length === 0 ? (
                                                    <span className="text-sm text-muted-foreground">
                                                        Sin especialidades
                                                    </span>
                                                ) : (
                                                    technician.specialties.map(
                                                        (specialty) => (
                                                            <Badge
                                                                key={
                                                                    specialty.id
                                                                }
                                                                variant="secondary"
                                                            >
                                                                {specialty.name ??
                                                                    'Categoría'}
                                                            </Badge>
                                                        ),
                                                    )
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {technician.availability.length}{' '}
                                            bloque(s)
                                        </TableCell>
                                        <TableCell>
                                            {technician.max_daily_visits ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    technician.is_active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                {technician.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${technician.name ?? 'técnico'}`}
                                                    onClick={() => {
                                                        setEditing(technician);
                                                        setFormOpen(true);
                                                    }}
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Desactivar ${technician.name ?? 'técnico'}`}
                                                    disabled={
                                                        !technician.is_active
                                                    }
                                                    onClick={() =>
                                                        setDeactivating(
                                                            technician,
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

                    {!loading && rows.length === 0 && !error && (
                        <EmptyState
                            icon={Wrench}
                            title="No hay técnicos que coincidan"
                            description="Ajuste los filtros o registre un técnico nuevo."
                        />
                    )}

                    <DataPagination
                        meta={data?.meta ?? null}
                        onPageChange={setPage}
                        disabled={loading}
                    />
                </Card>
            </div>

            {formOpen && (
                <TechnicianFormDialog
                    technician={editing}
                    onClose={() => setFormOpen(false)}
                    onSaved={() => {
                        setFormOpen(false);
                        reload();
                    }}
                />
            )}

            <ConfirmDialog
                open={deactivating !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeactivating(null);
                    }
                }}
                title="Desactivar técnico"
                description={`La cuenta de ${deactivating?.name ?? 'este técnico'} quedará inactiva.`}
                confirmLabel="Desactivar"
                destructive
                processing={action.processing}
                onConfirm={confirmDeactivate}
            />
        </>
    );
}

function TechnicianFormDialog({
    technician,
    onClose,
    onSaved,
}: {
    technician: AdminTechnician | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const categories = useApiResource<ServiceCategoryOption[]>(
        categoriesUrl.url(),
    );

    const form = useHttp<TechnicianFormData, AdminTechnician>(() => ({
        name: technician?.name ?? '',
        email: technician?.email ?? '',
        phone: technician?.phone ?? '',
        password: '',
        password_confirmation: '',
        is_active: technician?.is_active ?? true,
        max_daily_visits:
            technician?.max_daily_visits === null ||
            technician?.max_daily_visits === undefined
                ? ''
                : String(technician.max_daily_visits),
        notes: technician?.notes ?? '',
        specialty_ids:
            technician?.specialties.map((specialty) => specialty.id) ?? [],
        availability:
            technician?.availability.map((slot) => ({
                day_of_week: slot.day_of_week,
                start_time: slot.start_time,
                end_time: slot.end_time,
                is_available: slot.is_available,
            })) ?? [],
    }));

    const toggleSpecialty = (categoryId: number, checked: boolean) => {
        const current = form.data.specialty_ids;
        form.setData(
            'specialty_ids',
            checked
                ? [...current, categoryId]
                : current.filter((id) => id !== categoryId),
        );
    };

    const updateSlot = (index: number, patch: Partial<AvailabilityForm>) => {
        form.setData(
            'availability',
            form.data.availability.map((slot, current) =>
                current === index ? { ...slot, ...patch } : slot,
            ),
        );
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            onSuccess: () => {
                toast.success(
                    technician ? 'Técnico actualizado.' : 'Técnico creado.',
                );
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        };

        if (technician) {
            void form.patch(updateTechnician.url(technician.id), options);
        } else {
            void form.post(storeTechnician.url(), options);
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
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {technician ? 'Editar técnico' : 'Nuevo técnico'}
                    </DialogTitle>
                    <DialogDescription>
                        La cuenta se crea con el rol Técnico y acceso solo a sus
                        operaciones asignadas.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="technician-name">Nombre</Label>
                            <Input
                                id="technician-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.name)}
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="technician-email">Correo</Label>
                            <Input
                                id="technician-email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.email)}
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="technician-phone">Teléfono</Label>
                            <Input
                                id="technician-phone"
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.phone)}
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="technician-visits">
                                Visitas máximas por día
                            </Label>
                            <Input
                                id="technician-visits"
                                type="number"
                                min={1}
                                max={50}
                                value={form.data.max_daily_visits}
                                onChange={(event) =>
                                    form.setData(
                                        'max_daily_visits',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.max_daily_visits,
                                )}
                            />
                            <InputError
                                message={form.errors.max_daily_visits}
                            />
                        </div>
                    </div>

                    {!technician && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="technician-password">
                                    Contraseña
                                </Label>
                                <Input
                                    id="technician-password"
                                    type="password"
                                    value={form.data.password}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(form.errors.password)}
                                    autoComplete="new-password"
                                />
                                <InputError message={form.errors.password} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="technician-password-confirmation">
                                    Confirmar contraseña
                                </Label>
                                <Input
                                    id="technician-password-confirmation"
                                    type="password"
                                    value={form.data.password_confirmation}
                                    onChange={(event) =>
                                        form.setData(
                                            'password_confirmation',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="new-password"
                                />
                            </div>
                        </div>
                    )}

                    <div className="grid gap-2">
                        <Label htmlFor="technician-notes">Notas</Label>
                        <Textarea
                            id="technician-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            rows={2}
                        />
                        <InputError message={form.errors.notes} />
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        Cuenta activa
                    </label>

                    <div className="space-y-2">
                        <div className="flex items-center gap-2 text-sm font-medium">
                            <UserRound className="size-4" />
                            Especialidades
                        </div>
                        {categories.loading && (
                            <Skeleton className="h-16 w-full" />
                        )}
                        {!categories.loading &&
                            (categories.data ?? []).length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    No hay categorías activas en el catálogo.
                                </p>
                            )}
                        <div className="grid gap-2 sm:grid-cols-2">
                            {(categories.data ?? []).map((category) => (
                                <label
                                    key={category.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.specialty_ids.includes(
                                            category.id,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggleSpecialty(
                                                category.id,
                                                checked === true,
                                            )
                                        }
                                    />
                                    {category.name}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.specialty_ids} />
                    </div>

                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2 text-sm font-medium">
                                <CalendarClock className="size-4" />
                                Disponibilidad
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData('availability', [
                                        ...form.data.availability,
                                        emptySlot(),
                                    ])
                                }
                            >
                                <Plus />
                                Agregar bloque
                            </Button>
                        </div>

                        {form.data.availability.length === 0 && (
                            <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                                Sin bloques de disponibilidad.
                            </p>
                        )}

                        {form.data.availability.map((slot, index) => (
                            <div
                                key={index}
                                className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1.4fr_1fr_1fr_auto]"
                            >
                                <div className="grid gap-2">
                                    <Label htmlFor={`slot-${index}-day`}>
                                        Día
                                    </Label>
                                    <Select
                                        value={String(slot.day_of_week)}
                                        onValueChange={(value) =>
                                            updateSlot(index, {
                                                day_of_week: Number(value),
                                            })
                                        }
                                    >
                                        <SelectTrigger
                                            id={`slot-${index}-day`}
                                            className="w-full"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {dayLabels.map((label, day) => (
                                                <SelectItem
                                                    key={label}
                                                    value={String(day)}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor={`slot-${index}-start`}>
                                        Desde
                                    </Label>
                                    <Input
                                        id={`slot-${index}-start`}
                                        type="time"
                                        value={slot.start_time}
                                        onChange={(event) =>
                                            updateSlot(index, {
                                                start_time: event.target.value,
                                            })
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor={`slot-${index}-end`}>
                                        Hasta
                                    </Label>
                                    <Input
                                        id={`slot-${index}-end`}
                                        type="time"
                                        value={slot.end_time}
                                        onChange={(event) =>
                                            updateSlot(index, {
                                                end_time: event.target.value,
                                            })
                                        }
                                    />
                                </div>
                                <div className="flex items-end gap-2">
                                    <label className="flex items-center gap-2 pb-2 text-sm">
                                        <Checkbox
                                            checked={slot.is_available}
                                            onCheckedChange={(checked) =>
                                                updateSlot(index, {
                                                    is_available:
                                                        checked === true,
                                                })
                                            }
                                        />
                                        Disponible
                                    </label>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Quitar bloque"
                                        onClick={() =>
                                            form.setData(
                                                'availability',
                                                form.data.availability.filter(
                                                    (_, current) =>
                                                        current !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                                <InputError
                                    message={
                                        form.errors[
                                            `availability.${index}.start_time`
                                        ]
                                    }
                                    className="sm:col-span-4"
                                />
                            </div>
                        ))}
                    </div>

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

TechniciansIndex.layout = {
    breadcrumbs: [
        {
            title: 'Técnicos',
            href: techniciansPage(),
        },
    ],
};
