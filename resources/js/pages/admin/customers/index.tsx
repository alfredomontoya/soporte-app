import { Head, useHttp } from '@inertiajs/react';
import { MapPin, Pencil, Plus, Search, Trash2, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyCustomer,
    index as customersIndex,
    store as storeCustomer,
    update as updateCustomer,
} from '@/actions/App/Http/Controllers/Api/CustomerController';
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
import { useApiList } from '@/hooks/use-api-list';
import { index as customersPage } from '@/routes/admin/customers';
import type { AdminCustomer } from '@/types';

type AddressForm = {
    id?: number;
    label: string;
    address_line1: string;
    address_line2: string;
    city: string;
    postal_code: string;
    latitude: string;
    longitude: string;
    is_default: boolean;
};

type CustomerFormData = {
    name: string;
    email: string;
    phone: string;
    document_type: string;
    document_number: string;
    notes: string;
    addresses: AddressForm[];
};

const emptyAddress = (): AddressForm => ({
    label: '',
    address_line1: '',
    address_line2: '',
    city: '',
    postal_code: '',
    latitude: '',
    longitude: '',
    is_default: false,
});

export default function CustomersIndex() {
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [account, setAccount] = useState('all');
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<AdminCustomer | null>(null);
    const [deleting, setDeleting] = useState<AdminCustomer | null>(null);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error, reload } = useApiList<AdminCustomer>(
        customersIndex.url(),
        {
            search: searchTerm,
            status: account === 'all' ? undefined : account,
            page,
        },
    );

    const action = useHttp<{ page: number }, null>({ page: 1 });

    const confirmDelete = () => {
        if (deleting === null) {
            return;
        }

        void action.delete(destroyCustomer.url(deleting.id), {
            onSuccess: () => {
                toast.success('Cliente eliminado.');
                setDeleting(null);
                reload();
            },
            onError: () => toast.error('No se pudo eliminar el cliente.'),
        });
    };

    const rows = data?.data ?? [];

    return (
        <>
            <Head title="Clientes" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Clientes"
                    description="Datos de contacto, direcciones e historial de solicitudes."
                >
                    <Button
                        type="button"
                        onClick={() => {
                            setEditing(null);
                            setFormOpen(true);
                        }}
                    >
                        <Plus />
                        Nuevo cliente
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
                                placeholder="Buscar por nombre, documento o teléfono"
                                className="pl-9"
                                aria-label="Buscar clientes"
                            />
                        </div>
                        <Select
                            value={account}
                            onValueChange={(value) => {
                                setAccount(value);
                                setPage(1);
                            }}
                        >
                            <SelectTrigger className="w-full sm:w-48">
                                <SelectValue placeholder="Cuenta" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Todos</SelectItem>
                                <SelectItem value="with_account">
                                    Con cuenta
                                </SelectItem>
                                <SelectItem value="without_account">
                                    Sin cuenta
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
                                <TableHead>Cliente</TableHead>
                                <TableHead>Documento</TableHead>
                                <TableHead>Teléfono</TableHead>
                                <TableHead>Cuenta</TableHead>
                                <TableHead>Solicitudes</TableHead>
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
                                rows.map((customer) => (
                                    <TableRow key={customer.id}>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span className="font-medium">
                                                    {customer.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {customer.email ?? '—'}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {customer.document_number
                                                ? `${customer.document_type ?? ''} ${customer.document_number}`.trim()
                                                : '—'}
                                        </TableCell>
                                        <TableCell>
                                            {customer.phone ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            {customer.user ? (
                                                <Badge variant="secondary">
                                                    {customer.user.email}
                                                </Badge>
                                            ) : (
                                                <span className="text-sm text-muted-foreground">
                                                    Sin cuenta
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {customer.service_requests_count ??
                                                0}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${customer.name}`}
                                                    onClick={() => {
                                                        setEditing(customer);
                                                        setFormOpen(true);
                                                    }}
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Eliminar ${customer.name}`}
                                                    onClick={() =>
                                                        setDeleting(customer)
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
                            icon={Users}
                            title="No hay clientes que coincidan"
                            description="Ajuste los filtros o registre un cliente nuevo."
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
                <CustomerFormDialog
                    customer={editing}
                    onClose={() => setFormOpen(false)}
                    onSaved={() => {
                        setFormOpen(false);
                        reload();
                    }}
                />
            )}

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleting(null);
                    }
                }}
                title="Eliminar cliente"
                description={`El cliente ${deleting?.name ?? ''} se archivará y dejará de aparecer en la lista.`}
                confirmLabel="Eliminar"
                destructive
                processing={action.processing}
                onConfirm={confirmDelete}
            />
        </>
    );
}

function CustomerFormDialog({
    customer,
    onClose,
    onSaved,
}: {
    customer: AdminCustomer | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const form = useHttp<CustomerFormData, AdminCustomer>(() => ({
        name: customer?.name ?? '',
        email: customer?.email ?? '',
        phone: customer?.phone ?? '',
        document_type: customer?.document_type ?? '',
        document_number: customer?.document_number ?? '',
        notes: customer?.notes ?? '',
        addresses:
            customer?.addresses.map((address) => ({
                id: address.id,
                label: address.label ?? '',
                address_line1: address.address_line1,
                address_line2: address.address_line2 ?? '',
                city: address.city ?? '',
                postal_code: address.postal_code ?? '',
                latitude: address.latitude ?? '',
                longitude: address.longitude ?? '',
                is_default: address.is_default,
            })) ?? [],
    }));

    const updateAddress = (index: number, patch: Partial<AddressForm>) => {
        form.setData(
            'addresses',
            form.data.addresses.map((address, current) =>
                current === index ? { ...address, ...patch } : address,
            ),
        );
    };

    const setDefaultAddress = (index: number) => {
        form.setData(
            'addresses',
            form.data.addresses.map((address, current) => ({
                ...address,
                is_default: current === index,
            })),
        );
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            onSuccess: () => {
                toast.success(
                    customer ? 'Cliente actualizado.' : 'Cliente creado.',
                );
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        };

        if (customer) {
            void form.patch(updateCustomer.url(customer.id), options);
        } else {
            void form.post(storeCustomer.url(), options);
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
                        {customer ? 'Editar cliente' : 'Nuevo cliente'}
                    </DialogTitle>
                    <DialogDescription>
                        Registre los datos de contacto y las direcciones para el
                        cálculo de transporte.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="customer-name">Nombre</Label>
                            <Input
                                id="customer-name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.name)}
                            />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="customer-email">Correo</Label>
                            <Input
                                id="customer-email"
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
                            <Label htmlFor="customer-phone">Teléfono</Label>
                            <Input
                                id="customer-phone"
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.phone)}
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <div className="grid gap-2">
                                <Label htmlFor="customer-document-type">
                                    Tipo de documento
                                </Label>
                                <Input
                                    id="customer-document-type"
                                    value={form.data.document_type}
                                    onChange={(event) =>
                                        form.setData(
                                            'document_type',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="CI"
                                />
                                <InputError
                                    message={form.errors.document_type}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="customer-document-number">
                                    Número
                                </Label>
                                <Input
                                    id="customer-document-number"
                                    value={form.data.document_number}
                                    onChange={(event) =>
                                        form.setData(
                                            'document_number',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.document_number}
                                />
                            </div>
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="customer-notes">Notas</Label>
                        <Textarea
                            id="customer-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            rows={2}
                        />
                        <InputError message={form.errors.notes} />
                    </div>

                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="text-sm font-medium">
                                    Direcciones
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    La dirección marcada como principal se usa
                                    por defecto.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    form.setData('addresses', [
                                        ...form.data.addresses,
                                        emptyAddress(),
                                    ])
                                }
                            >
                                <Plus />
                                Agregar
                            </Button>
                        </div>

                        {form.data.addresses.length === 0 && (
                            <p className="rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                                Sin direcciones registradas.
                            </p>
                        )}

                        {form.data.addresses.map((address, index) => (
                            <div
                                key={address.id ?? `new-${index}`}
                                className="space-y-3 rounded-lg border p-4"
                            >
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2 text-sm font-medium">
                                        <MapPin className="size-4" />
                                        Dirección {index + 1}
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Quitar dirección"
                                        onClick={() =>
                                            form.setData(
                                                'addresses',
                                                form.data.addresses.filter(
                                                    (_, current) =>
                                                        current !== index,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`address-${index}-label`}
                                        >
                                            Etiqueta
                                        </Label>
                                        <Input
                                            id={`address-${index}-label`}
                                            value={address.label}
                                            onChange={(event) =>
                                                updateAddress(index, {
                                                    label: event.target.value,
                                                })
                                            }
                                            placeholder="Casa, oficina…"
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`address-${index}-city`}
                                        >
                                            Ciudad
                                        </Label>
                                        <Input
                                            id={`address-${index}-city`}
                                            value={address.city}
                                            onChange={(event) =>
                                                updateAddress(index, {
                                                    city: event.target.value,
                                                })
                                            }
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor={`address-${index}-line1`}>
                                        Dirección
                                    </Label>
                                    <Input
                                        id={`address-${index}-line1`}
                                        value={address.address_line1}
                                        onChange={(event) =>
                                            updateAddress(index, {
                                                address_line1:
                                                    event.target.value,
                                            })
                                        }
                                    />
                                    <InputError
                                        message={
                                            form.errors[
                                                `addresses.${index}.address_line1`
                                            ]
                                        }
                                    />
                                </div>

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`address-${index}-latitude`}
                                        >
                                            Latitud
                                        </Label>
                                        <Input
                                            id={`address-${index}-latitude`}
                                            value={address.latitude}
                                            onChange={(event) =>
                                                updateAddress(index, {
                                                    latitude:
                                                        event.target.value,
                                                })
                                            }
                                            placeholder="-17.7833"
                                        />
                                        <InputError
                                            message={
                                                form.errors[
                                                    `addresses.${index}.latitude`
                                                ]
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor={`address-${index}-longitude`}
                                        >
                                            Longitud
                                        </Label>
                                        <Input
                                            id={`address-${index}-longitude`}
                                            value={address.longitude}
                                            onChange={(event) =>
                                                updateAddress(index, {
                                                    longitude:
                                                        event.target.value,
                                                })
                                            }
                                            placeholder="-63.1821"
                                        />
                                        <InputError
                                            message={
                                                form.errors[
                                                    `addresses.${index}.longitude`
                                                ]
                                            }
                                        />
                                    </div>
                                </div>

                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={address.is_default}
                                        onCheckedChange={() =>
                                            setDefaultAddress(index)
                                        }
                                    />
                                    Dirección principal
                                </label>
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

CustomersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Clientes',
            href: customersPage(),
        },
    ],
};
