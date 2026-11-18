export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    meta: PaginationMeta;
};

export type RoleName = 'admin' | 'technician' | 'customer';

export type AdminUser = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    email_verified_at: string | null;
    roles: string[];
    role: RoleName | null;
    customer_id: number | null;
    technician_id: number | null;
    created_at: string;
};

export type CustomerAddressRecord = {
    id: number;
    label: string | null;
    address_line1: string;
    address_line2: string | null;
    city: string | null;
    postal_code: string | null;
    latitude: string | null;
    longitude: string | null;
    is_default: boolean;
};

export type AdminCustomer = {
    id: number;
    user_id: number | null;
    name: string;
    email: string | null;
    phone: string | null;
    document_type: string | null;
    document_number: string | null;
    notes: string | null;
    user: {
        id: number;
        name: string;
        email: string;
        is_active: boolean;
    } | null;
    addresses: CustomerAddressRecord[];
    service_requests_count: number | null;
    created_at: string;
};

export type TechnicianSpecialty = {
    id: number;
    name: string | null;
};

export type TechnicianAvailabilitySlot = {
    id: number;
    day_of_week: number;
    start_time: string;
    end_time: string;
    is_available: boolean;
};

export type AdminTechnician = {
    id: number;
    user_id: number;
    name: string | null;
    email: string | null;
    phone: string | null;
    is_active: boolean;
    max_daily_visits: number | null;
    notes: string | null;
    specialties: TechnicianSpecialty[];
    availability: TechnicianAvailabilitySlot[];
    created_at: string;
};

export type BranchRecord = {
    id: number;
    code: string;
    name: string;
    address: string;
    city: string | null;
    phone: string | null;
    latitude: string;
    longitude: string;
    opening_hours: string | null;
    is_active: boolean;
    created_at: string;
};

export type RecentQuotation = {
    id: number;
    code: string;
    customer: string | null;
    status: string;
    total: number;
    currency: string;
    created_at: string;
};

export type DashboardScope = 'admin' | 'technician' | 'customer' | 'guest';

export type DashboardProps = {
    scope: DashboardScope;
    stats: Record<string, number>;
    requestsByStatus: { status: string; total: number }[];
    recentQuotations: RecentQuotation[];
};

export type ServiceCategoryOption = {
    id: number;
    name: string;
    code?: string | null;
};
