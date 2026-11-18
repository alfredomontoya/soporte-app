import { Head, Link, useHttp, usePage } from '@inertiajs/react';
import { ClipboardList, Eye, Plus, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { index as branchesApi } from '@/actions/App/Http/Controllers/Api/BranchController';
import {
    channels as channelsApi,
    modalities as modalitiesApi,
    services as servicesApi,
} from '@/actions/App/Http/Controllers/Api/CatalogController';
import { index as customersApi } from '@/actions/App/Http/Controllers/Api/CustomerController';
import {
    index as requestsApi,
    store as storeRequest,
} from '@/actions/App/Http/Controllers/Api/ServiceRequestController';
import { DataPagination } from '@/components/admin/data-pagination';
import { EmptyState } from '@/components/admin/empty-state';
import { PageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
import { formatDateTime, formatMoney } from '@/lib/format';
import {
    index as requestsPage,
    show as requestShowPage,
} from '@/routes/requests';
import type {
    AdminCustomer,
    BranchRecord,
    CatalogServiceOption,
    ChannelOption,
    ModalityOption,
    ServiceRequestRecord,
} from '@/types';
import {
    requestStatusBadgeVariant,
    requestStatusLabels,
} from '@/types/support';

type RequestFormData = {
    customer_id: string;
    channel_id: string;
    modality_id: string;
    branch_id: string;
    customer_address_id: string;
    notes: string;
    items: { service_id: string; quantity: string }[];
};

export default function RequestsIndex() {
    const { auth } = usePage().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [status, setStatus] = useState('all');
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error, reload } = useApiList<ServiceRequestRecord>(
        requestsApi.url(),
        {
            search: searchTerm,
            status: status === 'all' ? undefined : status,
            page,
        },
    );

    const rows = data?.data ?? [];

    return (
        <>
            <Head title="Solicitudes" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Solicitudes"
                    description="Registro, seguimiento y estado de cada solicitud de servicio."
                >
                    {can('manage requests') && (
                        <Button type="button" onClick={() => setFormOpen(true)}>
                            <Plus />
                            Nueva solicitud
                        </Button>
                    )}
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
                                placeholder="Buscar por código o cliente"
                                className="pl-9"
                                aria-label="Buscar solicitudes"
                            />
                        </div>
                        <Select
                            value={status}
                            onValueChange={(value) => {
                                setStatus(value);
                                setPage(1);
                            }}
                        >
                            <SelectTrigger className="w-full sm:w-56">
                                <SelectValue placeholder="Estado" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los estados
                                </SelectItem>
                                {Object.entries(requestStatusLabels).map(
                                    ([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ),
                                )}
                            </SelectContent>
                        </Select>
                    </div>

                    {error && (
                        <p className="p-4 text-sm text-destructive">{error}</p>
                    )}

                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Solicitud</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Canal</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Cotización</TableHead>
                                <TableHead>Próxima visita</TableHead>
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
                                rows.map((request) => {
                                    const nextVisit = request.visits.find(
                                        (visit) => visit.status === 'scheduled',
                                    );

                                    return (
                                        <TableRow key={request.id}>
                                            <TableCell>
                                                <Link
                                                    href={requestShowPage.url(
                                                        request.id,
                                                    )}
                                                    className="font-medium hover:underline"
                                                >
                                                    {request.code}
                                                </Link>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatDateTime(
                                                        request.created_at,
                                                    )}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-col">
                                                    <span>
                                                        {request.customer
                                                            .name ?? '—'}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {request.customer
                                                            .phone ?? '—'}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {request.channel.name ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={
                                                        requestStatusBadgeVariant[
                                                            request.status
                                                        ]
                                                    }
                                                >
                                                    {
                                                        requestStatusLabels[
                                                            request.status
                                                        ]
                                                    }
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                {request.latest_quotation ? (
                                                    <div className="flex flex-col">
                                                        <span className="font-medium">
                                                            {formatMoney(
                                                                request
                                                                    .latest_quotation
                                                                    .total,
                                                                request
                                                                    .latest_quotation
                                                                    .currency,
                                                            )}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            v
                                                            {
                                                                request
                                                                    .latest_quotation
                                                                    .version
                                                            }{' '}
                                                            ·{' '}
                                                            {
                                                                request
                                                                    .latest_quotation
                                                                    .status
                                                            }
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <span className="text-sm text-muted-foreground">
                                                        Sin cotización
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {nextVisit
                                                    ? formatDateTime(
                                                          nextVisit.scheduled_at,
                                                      )
                                                    : '—'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={requestShowPage.url(
                                                            request.id,
                                                        )}
                                                    >
                                                        <Eye />
                                                        Ver
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                        </TableBody>
                    </Table>

                    {!loading && rows.length === 0 && !error && (
                        <EmptyState
                            icon={ClipboardList}
                            title="No hay solicitudes que coincidan"
                            description="Ajuste los filtros o registre una solicitud nueva."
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
                <RequestFormDialog
                    onClose={() => setFormOpen(false)}
                    onSaved={() => {
                        setFormOpen(false);
                        reload();
                    }}
                />
            )}
        </>
    );
}

function RequestFormDialog({
    onClose,
    onSaved,
}: {
    onClose: () => void;
    onSaved: () => void;
}) {
    const customers = useApiList<AdminCustomer>(customersApi.url(), {
        page: 1,
        per_page: 100,
    });
    const channels = useApiResource<ChannelOption[]>(channelsApi.url());
    const modalities = useApiResource<ModalityOption[]>(modalitiesApi.url());
    const services = useApiResource<CatalogServiceOption[]>(servicesApi.url());
    const branches = useApiResource<BranchRecord[]>(branchesApi.url());

    const form = useHttp<RequestFormData, ServiceRequestRecord>(() => ({
        customer_id: '',
        channel_id: '',
        modality_id: '',
        branch_id: '',
        customer_address_id: '',
        notes: '',
        items: [{ service_id: '', quantity: '1' }],
    }));

    const customerOptions = customers.data?.data ?? [];
    const selectedCustomer = customerOptions.find(
        (customer) => String(customer.id) === form.data.customer_id,
    );

    const updateItem = (
        index: number,
        patch: Partial<{ service_id: string; quantity: string }>,
    ) => {
        form.setData(
            'items',
            form.data.items.map((item, current) =>
                current === index ? { ...item, ...patch } : item,
            ),
        );
    };

    const addItem = () => {
        form.setData('items', [
            ...form.data.items,
            { service_id: '', quantity: '1' },
        ]);
    };

    const removeItem = (index: number) => {
        form.setData(
            'items',
            form.data.items.filter((_, current) => current !== index),
        );
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        void form.post(storeRequest.url(), {
            onSuccess: () => {
                toast.success('Solicitud registrada.');
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        });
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
                    <DialogTitle>Nueva solicitud</DialogTitle>
                    <DialogDescription>
                        Registre el cliente, el canal de origen y los servicios
                        solicitados. Los importes se calculan en la cotización.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Cliente</Label>
                            <Select
                                value={form.data.customer_id}
                                onValueChange={(value) => {
                                    form.setData('customer_id', value);
                                    form.setData('customer_address_id', '');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Seleccione un cliente" />
                                </SelectTrigger>
                                <SelectContent>
                                    {customerOptions.map((customer) => (
                                        <SelectItem
                                            key={customer.id}
                                            value={String(customer.id)}
                                        >
                                            {customer.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.customer_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Canal de origen</Label>
                            <Select
                                value={form.data.channel_id}
                                onValueChange={(value) =>
                                    form.setData('channel_id', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Seleccione un canal" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(channels.data ?? []).map((channel) => (
                                        <SelectItem
                                            key={channel.id}
                                            value={String(channel.id)}
                                        >
                                            {channel.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.channel_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Modalidad</Label>
                            <Select
                                value={form.data.modality_id}
                                onValueChange={(value) =>
                                    form.setData('modality_id', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Seleccione una modalidad" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(modalities.data ?? []).map((modality) => (
                                        <SelectItem
                                            key={modality.id}
                                            value={String(modality.id)}
                                        >
                                            {modality.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.modality_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Sucursal</Label>
                            <Select
                                value={form.data.branch_id}
                                onValueChange={(value) =>
                                    form.setData('branch_id', value)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Opcional" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(branches.data ?? []).map((branch) => (
                                        <SelectItem
                                            key={branch.id}
                                            value={String(branch.id)}
                                        >
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.branch_id} />
                        </div>

                        <div className="grid gap-2 sm:col-span-2">
                            <Label>Dirección de servicio</Label>
                            <Select
                                value={form.data.customer_address_id}
                                onValueChange={(value) =>
                                    form.setData('customer_address_id', value)
                                }
                                disabled={selectedCustomer === undefined}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Opcional" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(selectedCustomer?.addresses ?? []).map(
                                        (address) => (
                                            <SelectItem
                                                key={address.id}
                                                value={String(address.id)}
                                            >
                                                {address.address_line1}
                                                {address.city
                                                    ? `, ${address.city}`
                                                    : ''}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={form.errors.customer_address_id}
                            />
                        </div>
                    </div>

                    <div className="space-y-3">
                        <div className="flex items-center justify-between">
                            <Label>Servicios solicitados</Label>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={addItem}
                            >
                                <Plus />
                                Agregar
                            </Button>
                        </div>

                        {form.data.items.map((item, index) => (
                            <div
                                key={`item-${index}`}
                                className="grid gap-3 sm:grid-cols-[1fr_120px_auto]"
                            >
                                <Select
                                    value={item.service_id}
                                    onValueChange={(value) =>
                                        updateItem(index, {
                                            service_id: value,
                                        })
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Seleccione un servicio" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {(services.data ?? []).map(
                                            (service) => (
                                                <SelectItem
                                                    key={service.id}
                                                    value={String(service.id)}
                                                >
                                                    {service.name}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <Input
                                    type="number"
                                    min={1}
                                    max={50}
                                    value={item.quantity}
                                    onChange={(event) =>
                                        updateItem(index, {
                                            quantity: event.target.value,
                                        })
                                    }
                                    aria-label="Cantidad"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => removeItem(index)}
                                    disabled={form.data.items.length === 1}
                                    aria-label="Quitar servicio"
                                >
                                    ×
                                </Button>
                                {form.errors[`items.${index}.service_id`] && (
                                    <p className="text-sm text-destructive sm:col-span-3">
                                        {
                                            form.errors[
                                                `items.${index}.service_id`
                                            ]
                                        }
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="request-notes">Observaciones</Label>
                        <Textarea
                            id="request-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                            rows={3}
                        />
                        <InputError message={form.errors.notes} />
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
                            {form.processing ? 'Guardando…' : 'Registrar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

RequestsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Solicitudes',
            href: requestsPage(),
        },
    ],
};
