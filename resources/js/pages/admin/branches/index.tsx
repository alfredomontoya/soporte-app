import { Head, useHttp } from '@inertiajs/react';
import { Building2, MapPin, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyBranch,
    index as branchesIndex,
    store as storeBranch,
    update as updateBranch,
} from '@/actions/App/Http/Controllers/Api/BranchController';
import { ConfirmDialog } from '@/components/admin/confirm-dialog';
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
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useApiResource } from '@/hooks/use-api-list';
import { index as branchesPage } from '@/routes/admin/branches';
import type { BranchRecord } from '@/types';

type BranchFormData = {
    code: string;
    name: string;
    address: string;
    city: string;
    phone: string;
    latitude: string;
    longitude: string;
    opening_hours: string;
    is_active: boolean;
};

export default function BranchesIndex() {
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<BranchRecord | null>(null);
    const [deactivating, setDeactivating] = useState<BranchRecord | null>(null);
    const [version, setVersion] = useState(0);

    useEffect(() => {
        const timer = window.setTimeout(() => setSearchTerm(search), 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error } = useApiResource<BranchRecord[]>(
        `${branchesIndex.url()}?search=${encodeURIComponent(searchTerm)}&v=${version}`,
    );

    const action = useHttp<{ page: number }, BranchRecord>({ page: 1 });

    const rows = (data ?? []).filter((branch) => {
        if (searchTerm === '') {
            return true;
        }

        const term = searchTerm.toLowerCase();

        return (
            branch.name.toLowerCase().includes(term) ||
            branch.code.toLowerCase().includes(term) ||
            (branch.city ?? '').toLowerCase().includes(term)
        );
    });

    const confirmDeactivate = () => {
        if (deactivating === null) {
            return;
        }

        void action.delete(destroyBranch.url(deactivating.id), {
            onSuccess: () => {
                toast.success('Sucursal desactivada.');
                setDeactivating(null);
                setVersion((current) => current + 1);
            },
            onError: () => toast.error('No se pudo desactivar la sucursal.'),
        });
    };

    return (
        <>
            <Head title="Sucursales" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Sucursales"
                    description="Orígenes de transporte y puntos de atención del taller."
                >
                    <Button
                        type="button"
                        onClick={() => {
                            setEditing(null);
                            setFormOpen(true);
                        }}
                    >
                        <Plus />
                        Nueva sucursal
                    </Button>
                </PageHeader>

                <Card className="gap-0 overflow-hidden py-0">
                    <div className="border-b p-4">
                        <div className="relative w-full sm:max-w-xs">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Buscar por nombre, código o ciudad"
                                className="pl-9"
                                aria-label="Buscar sucursales"
                            />
                        </div>
                    </div>

                    {error && (
                        <p className="p-4 text-sm text-destructive">{error}</p>
                    )}

                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Dirección</TableHead>
                                <TableHead>Ciudad</TableHead>
                                <TableHead>Teléfono</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {loading &&
                                Array.from({ length: 4 }).map((_, index) => (
                                    <TableRow key={`skeleton-${index}`}>
                                        <TableCell colSpan={6}>
                                            <Skeleton className="h-8 w-full" />
                                        </TableCell>
                                    </TableRow>
                                ))}

                            {!loading &&
                                rows.map((branch) => (
                                    <TableRow key={branch.id}>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span className="font-medium">
                                                    {branch.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {branch.code}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex items-center gap-2">
                                                <MapPin className="size-4 text-muted-foreground" />
                                                {branch.address}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {branch.city ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            {branch.phone ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    branch.is_active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                {branch.is_active
                                                    ? 'Activa'
                                                    : 'Inactiva'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${branch.name}`}
                                                    onClick={() => {
                                                        setEditing(branch);
                                                        setFormOpen(true);
                                                    }}
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Desactivar ${branch.name}`}
                                                    disabled={!branch.is_active}
                                                    onClick={() =>
                                                        setDeactivating(branch)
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
                            icon={Building2}
                            title="No hay sucursales"
                            description="Registre la primera sucursal para calcular el transporte."
                        />
                    )}
                </Card>
            </div>

            {formOpen && (
                <BranchFormDialog
                    branch={editing}
                    onClose={() => setFormOpen(false)}
                    onSaved={() => {
                        setFormOpen(false);
                        setVersion((current) => current + 1);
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
                title="Desactivar sucursal"
                description={`La sucursal ${deactivating?.name ?? ''} dejará de ofrecerse como origen de servicio.`}
                confirmLabel="Desactivar"
                destructive
                processing={action.processing}
                onConfirm={confirmDeactivate}
            />
        </>
    );
}

function BranchFormDialog({
    branch,
    onClose,
    onSaved,
}: {
    branch: BranchRecord | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const form = useHttp<BranchFormData, BranchRecord>(() => ({
        code: branch?.code ?? '',
        name: branch?.name ?? '',
        address: branch?.address ?? '',
        city: branch?.city ?? '',
        phone: branch?.phone ?? '',
        latitude: branch?.latitude ?? '',
        longitude: branch?.longitude ?? '',
        opening_hours: branch?.opening_hours ?? '',
        is_active: branch?.is_active ?? true,
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            onSuccess: () => {
                toast.success(
                    branch ? 'Sucursal actualizada.' : 'Sucursal creada.',
                );
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        };

        if (branch) {
            void form.patch(updateBranch.url(branch.id), options);
        } else {
            void form.post(storeBranch.url(), options);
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
                        {branch ? 'Editar sucursal' : 'Nueva sucursal'}
                    </DialogTitle>
                    <DialogDescription>
                        Las coordenadas se usan como origen del cálculo de
                        distancia.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="branch-code">Código</Label>
                            <Input
                                id="branch-code"
                                value={form.data.code}
                                onChange={(event) =>
                                    form.setData('code', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.code)}
                                placeholder="CENTRAL"
                            />
                            <InputError message={form.errors.code} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="branch-name">Nombre</Label>
                            <Input
                                id="branch-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.name)}
                            />
                            <InputError message={form.errors.name} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="branch-address">Dirección</Label>
                        <Input
                            id="branch-address"
                            value={form.data.address}
                            onChange={(event) =>
                                form.setData('address', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.address)}
                        />
                        <InputError message={form.errors.address} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="branch-city">Ciudad</Label>
                            <Input
                                id="branch-city"
                                value={form.data.city}
                                onChange={(event) =>
                                    form.setData('city', event.target.value)
                                }
                            />
                            <InputError message={form.errors.city} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="branch-phone">Teléfono</Label>
                            <Input
                                id="branch-phone"
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="branch-latitude">Latitud</Label>
                            <Input
                                id="branch-latitude"
                                value={form.data.latitude}
                                onChange={(event) =>
                                    form.setData('latitude', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.latitude)}
                                placeholder="-17.7833"
                            />
                            <InputError message={form.errors.latitude} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="branch-longitude">Longitud</Label>
                            <Input
                                id="branch-longitude"
                                value={form.data.longitude}
                                onChange={(event) =>
                                    form.setData(
                                        'longitude',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(form.errors.longitude)}
                                placeholder="-63.1821"
                            />
                            <InputError message={form.errors.longitude} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="branch-hours">Horario</Label>
                        <Input
                            id="branch-hours"
                            value={form.data.opening_hours}
                            onChange={(event) =>
                                form.setData(
                                    'opening_hours',
                                    event.target.value,
                                )
                            }
                            placeholder="Lun-Vie 08:00-18:00"
                        />
                        <InputError message={form.errors.opening_hours} />
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        Sucursal activa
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

BranchesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Sucursales',
            href: branchesPage(),
        },
    ],
};
