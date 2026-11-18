import { Head, useHttp } from '@inertiajs/react';
import { Pencil, Plus, Search, UserX, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
    destroy as destroyUser,
    index as usersIndex,
    store as storeUser,
    update as updateUser,
} from '@/actions/App/Http/Controllers/Api/UserController';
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
import { useApiList } from '@/hooks/use-api-list';
import { index as usersPage } from '@/routes/admin/users';
import type { AdminUser, RoleName } from '@/types';

const roleLabels: Record<RoleName, string> = {
    admin: 'Administrador',
    technician: 'Técnico',
    customer: 'Cliente',
};

type UserFormData = {
    name: string;
    email: string;
    phone: string;
    role: string;
    is_active: boolean;
    password: string;
    password_confirmation: string;
};

export default function UsersIndex() {
    const [search, setSearch] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [role, setRole] = useState('all');
    const [status, setStatus] = useState('all');
    const [page, setPage] = useState(1);
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<AdminUser | null>(null);
    const [deactivating, setDeactivating] = useState<AdminUser | null>(null);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setSearchTerm(search);
            setPage(1);
        }, 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const { data, loading, error, reload } = useApiList<AdminUser>(
        usersIndex.url(),
        {
            search: searchTerm,
            role: role === 'all' ? undefined : role,
            status: status === 'all' ? undefined : status,
            page,
        },
    );

    const action = useHttp<{ page: number }, AdminUser>({ page: 1 });

    const openCreate = () => {
        setEditing(null);
        setFormOpen(true);
    };

    const openEdit = (user: AdminUser) => {
        setEditing(user);
        setFormOpen(true);
    };

    const confirmDeactivate = () => {
        if (deactivating === null) {
            return;
        }

        void action.delete(destroyUser.url(deactivating.id), {
            onSuccess: () => {
                toast.success('Usuario desactivado.');
                setDeactivating(null);
                reload();
            },
            onError: () => toast.error('No se pudo desactivar el usuario.'),
        });
    };

    const rows = data?.data ?? [];

    return (
        <>
            <Head title="Usuarios" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Usuarios"
                    description="Administre las cuentas y los roles del sistema."
                >
                    <Button type="button" onClick={openCreate}>
                        <Plus />
                        Nuevo usuario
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
                                aria-label="Buscar usuarios"
                            />
                        </div>
                        <Select
                            value={role}
                            onValueChange={(value) => {
                                setRole(value);
                                setPage(1);
                            }}
                        >
                            <SelectTrigger className="w-full sm:w-44">
                                <SelectValue placeholder="Rol" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Todos los roles
                                </SelectItem>
                                <SelectItem value="admin">
                                    Administrador
                                </SelectItem>
                                <SelectItem value="technician">
                                    Técnico
                                </SelectItem>
                                <SelectItem value="customer">
                                    Cliente
                                </SelectItem>
                            </SelectContent>
                        </Select>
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
                                <TableHead>Usuario</TableHead>
                                <TableHead>Rol</TableHead>
                                <TableHead>Teléfono</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Registro</TableHead>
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
                                rows.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell>
                                            <div className="flex flex-col">
                                                <span className="font-medium">
                                                    {user.name}
                                                </span>
                                                <span className="text-xs text-muted-foreground">
                                                    {user.email}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {user.role ? (
                                                <Badge variant="secondary">
                                                    {roleLabels[
                                                        user.role as RoleName
                                                    ] ?? user.role}
                                                </Badge>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Sin rol
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {user.phone ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    user.is_active
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                {user.is_active
                                                    ? 'Activo'
                                                    : 'Inactivo'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {new Date(
                                                user.created_at,
                                            ).toLocaleDateString('es-BO')}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${user.name}`}
                                                    onClick={() =>
                                                        openEdit(user)
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Desactivar ${user.name}`}
                                                    disabled={!user.is_active}
                                                    onClick={() =>
                                                        setDeactivating(user)
                                                    }
                                                >
                                                    <UserX />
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
                            title="No hay usuarios que coincidan"
                            description="Ajuste los filtros o cree una cuenta nueva."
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
                <UserFormDialog
                    user={editing}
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
                title="Desactivar usuario"
                description={`La cuenta de ${deactivating?.name ?? 'este usuario'} dejará de poder iniciar sesión.`}
                confirmLabel="Desactivar"
                destructive
                processing={action.processing}
                onConfirm={confirmDeactivate}
            />
        </>
    );
}

function UserFormDialog({
    user,
    onClose,
    onSaved,
}: {
    user: AdminUser | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const form = useHttp<UserFormData, AdminUser>(() => ({
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        role: user?.role ?? 'customer',
        is_active: user?.is_active ?? true,
        password: '',
        password_confirmation: '',
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            onSuccess: () => {
                toast.success(
                    user ? 'Usuario actualizado.' : 'Usuario creado.',
                );
                onSaved();
            },
            onError: () => toast.error('Revise los campos marcados.'),
        };

        if (user) {
            void form.patch(updateUser.url(user.id), options);
        } else {
            void form.post(storeUser.url(), options);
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
                        {user ? 'Editar usuario' : 'Nuevo usuario'}
                    </DialogTitle>
                    <DialogDescription>
                        {user
                            ? 'Actualice los datos de la cuenta y su rol.'
                            : 'Cree una cuenta y asígnele un rol del sistema.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="user-name">Nombre</Label>
                        <Input
                            id="user-name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.name)}
                            autoComplete="name"
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="user-email">Correo</Label>
                            <Input
                                id="user-email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) =>
                                    form.setData('email', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.email)}
                                autoComplete="email"
                            />
                            <InputError message={form.errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="user-phone">Teléfono</Label>
                            <Input
                                id="user-phone"
                                value={form.data.phone}
                                onChange={(event) =>
                                    form.setData('phone', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.phone)}
                                autoComplete="tel"
                            />
                            <InputError message={form.errors.phone} />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="user-role">Rol</Label>
                            <Select
                                value={form.data.role}
                                onValueChange={(value) =>
                                    form.setData('role', value)
                                }
                            >
                                <SelectTrigger
                                    id="user-role"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Seleccione un rol" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="admin">
                                        Administrador
                                    </SelectItem>
                                    <SelectItem value="technician">
                                        Técnico
                                    </SelectItem>
                                    <SelectItem value="customer">
                                        Cliente
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.role} />
                        </div>
                        <div className="flex items-end">
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'is_active',
                                            checked === true,
                                        )
                                    }
                                />
                                Cuenta activa
                            </label>
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="user-password">
                                Contraseña
                                {user ? ' (opcional)' : ''}
                            </Label>
                            <Input
                                id="user-password"
                                type="password"
                                value={form.data.password}
                                onChange={(event) =>
                                    form.setData('password', event.target.value)
                                }
                                aria-invalid={Boolean(form.errors.password)}
                                autoComplete="new-password"
                            />
                            <InputError message={form.errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="user-password-confirmation">
                                Confirmar contraseña
                            </Label>
                            <Input
                                id="user-password-confirmation"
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

UsersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Usuarios',
            href: usersPage(),
        },
    ],
};
