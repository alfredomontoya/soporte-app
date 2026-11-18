export type ServiceRequestStatus =
    | 'pending_review'
    | 'needs_information'
    | 'quoted'
    | 'awaiting_customer'
    | 'confirmed'
    | 'scheduled'
    | 'in_progress'
    | 'awaiting_approval'
    | 'completed'
    | 'delivered'
    | 'cancelled';

export type VisitStatus =
    | 'scheduled'
    | 'in_progress'
    | 'completed'
    | 'cancelled';

export type ServiceRequestItem = {
    id: number;
    service_id: number | null;
    combo_id: number | null;
    name: string | null;
    quantity: number;
};

export type ServiceRequestVisit = {
    id: number;
    technician_id: number | null;
    technician: string | null;
    scheduled_at: string | null;
    finished_at: string | null;
    status: VisitStatus;
    address: string | null;
    notes: string | null;
};

export type ServiceRequestHistoryEntry = {
    id: number;
    from_status: string | null;
    to_status: string;
    note: string | null;
    changed_by: string | null;
    created_at: string | null;
};

export type ServiceRequestQuotationSummary = {
    id: number;
    code: string;
    version: number;
    status: string;
    currency: string;
    total: string;
    valid_until: string | null;
};

export type ServiceRequestRecord = {
    id: number;
    code: string;
    status: ServiceRequestStatus;
    distance_km: string | null;
    notes: string | null;
    requested_at: string | null;
    created_at: string;
    customer: {
        id: number | null;
        user_id: number | null;
        name: string | null;
        email: string | null;
        phone: string | null;
    };
    branch: { id: number; name: string } | null;
    channel: { id: number | null; code: string | null; name: string | null };
    modality: { id: number | null; code: string | null; name: string | null };
    address: {
        id: number;
        label: string | null;
        address_line1: string;
        address_line2: string | null;
        city: string | null;
        latitude: string | null;
        longitude: string | null;
    } | null;
    items: ServiceRequestItem[];
    latest_quotation: ServiceRequestQuotationSummary | null;
    visits: ServiceRequestVisit[];
    status_history: ServiceRequestHistoryEntry[];
};

export type ServiceVisitRecord = {
    id: number;
    service_request_id: number;
    request: {
        id: number | null;
        code: string | null;
        status: string | null;
        customer: string | null;
        address: string | null;
    };
    technician_id: number | null;
    technician: {
        id: number;
        name: string | null;
        phone: string | null;
    } | null;
    scheduled_at: string | null;
    finished_at: string | null;
    status: VisitStatus;
    address: string | null;
    notes: string | null;
    created_at: string;
};

export type ChannelOption = {
    id: number;
    code: string;
    name: string;
};

export type ModalityOption = {
    id: number;
    code: string;
    name: string;
};

export type CatalogServiceOption = {
    id: number;
    name: string;
    current_price: string | null;
    currency: string | null;
};

export type RequestAction =
    | 'approve'
    | 'reject'
    | 'needs_information'
    | 'schedule'
    | 'start'
    | 'complete'
    | 'deliver'
    | 'cancel';

export type VisitAction = 'start' | 'complete' | 'cancel';

export const requestStatusLabels: Record<ServiceRequestStatus, string> = {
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

export const visitStatusLabels: Record<VisitStatus, string> = {
    scheduled: 'Programada',
    in_progress: 'En progreso',
    completed: 'Completada',
    cancelled: 'Cancelada',
};

export const requestStatusBadgeVariant: Record<
    ServiceRequestStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    pending_review: 'secondary',
    needs_information: 'destructive',
    quoted: 'outline',
    awaiting_customer: 'outline',
    confirmed: 'default',
    scheduled: 'default',
    in_progress: 'default',
    awaiting_approval: 'outline',
    completed: 'secondary',
    delivered: 'secondary',
    cancelled: 'destructive',
};

export const visitStatusBadgeVariant: Record<
    VisitStatus,
    'default' | 'secondary' | 'outline' | 'destructive'
> = {
    scheduled: 'outline',
    in_progress: 'default',
    completed: 'secondary',
    cancelled: 'destructive',
};
