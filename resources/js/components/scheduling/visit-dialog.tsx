import { useHttp } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import {
    store as storeVisit,
    technicians as techniciansApi,
    update as updateVisit,
} from '@/actions/App/Http/Controllers/Api/VisitController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import { useApiResource } from '@/hooks/use-api-list';
import type { AdminTechnician, ServiceVisitRecord } from '@/types';

export type VisitDialogTarget = {
    id: number;
    technician_id: number | null;
    scheduled_at: string | null;
    address: string | null;
    notes: string | null;
};

export function VisitDialog({
    requestId,
    visit,
    defaultAddress = '',
    onClose,
    onSaved,
}: {
    requestId: number;
    visit: VisitDialogTarget | null;
    defaultAddress?: string;
    onClose: () => void;
    onSaved: () => void;
}) {
    const technicians = useApiResource<AdminTechnician[]>(techniciansApi.url());

    const form = useHttp<
        {
            technician_id: string;
            scheduled_at: string;
            address: string;
            notes: string;
        },
        ServiceVisitRecord
    >(() => ({
        technician_id: visit?.technician_id ? String(visit.technician_id) : '',
        scheduled_at: visit?.scheduled_at
            ? visit.scheduled_at.slice(0, 16)
            : '',
        address: visit?.address ?? defaultAddress,
        notes: visit?.notes ?? '',
    }));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    visit ? 'Visita reprogramada.' : 'Visita programada.',
                );
                onSaved();
            },
            onError: () =>
                toast.error(
                    'No se pudo guardar la visita. Verifique el horario y la disponibilidad.',
                ),
        };

        if (visit) {
            void form.patch(updateVisit.url(visit.id), options);
        } else {
            void form.post(storeVisit.url(requestId), options);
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
                        {visit ? 'Reprogramar visita' : 'Programar visita'}
                    </DialogTitle>
                    <DialogDescription>
                        El sistema valida la disponibilidad del técnico y evita
                        horarios superpuestos.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label>Técnico</Label>
                        <Select
                            value={form.data.technician_id}
                            onValueChange={(value) =>
                                form.setData('technician_id', value)
                            }
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="Seleccione un técnico" />
                            </SelectTrigger>
                            <SelectContent>
                                {(technicians.data ?? []).map((technician) => (
                                    <SelectItem
                                        key={technician.id}
                                        value={String(technician.id)}
                                    >
                                        {technician.name ??
                                            `Técnico #${technician.id}`}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.technician_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="visit-scheduled-at">Fecha y hora</Label>
                        <Input
                            id="visit-scheduled-at"
                            type="datetime-local"
                            value={form.data.scheduled_at}
                            onChange={(event) =>
                                form.setData('scheduled_at', event.target.value)
                            }
                        />
                        <InputError message={form.errors.scheduled_at} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="visit-address">Dirección</Label>
                        <Input
                            id="visit-address"
                            value={form.data.address}
                            onChange={(event) =>
                                form.setData('address', event.target.value)
                            }
                        />
                        <InputError message={form.errors.address} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="visit-notes">Notas</Label>
                        <Textarea
                            id="visit-notes"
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
                            {form.processing ? 'Guardando…' : 'Guardar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
