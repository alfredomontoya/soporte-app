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

export type BackupStatus = 'running' | 'completed' | 'failed';

export type BackupFrequency = 'daily' | 'weekly' | 'monthly';

export type BackupRecord = {
    id: number;
    filename: string;
    disk: string;
    size_bytes: number | null;
    checksum: string | null;
    status: BackupStatus;
    created_by: number | null;
    backup_schedule_id: number | null;
    creator: { id: number; name: string } | null;
    finished_at: string | null;
    created_at: string;
    can_restore: boolean;
    download_url: string;
};

export type BackupScheduleRecord = {
    id: number;
    frequency: BackupFrequency;
    frequency_label: string;
    frequency_description: string | null;
    time: string;
    retention_days: number;
    is_active: boolean;
    last_run_at: string | null;
    next_run_at: string | null;
    created_at: string;
};

export type BackupLogRecord = {
    id: number;
    backup_record_id: number | null;
    backup_schedule_id: number | null;
    action: string;
    action_label: string;
    status: BackupStatus;
    message: string | null;
    executed_by: number | null;
    executor: { id: number; name: string } | null;
    record: { id: number; filename: string } | null;
    schedule: { id: number; frequency: string; time: string } | null;
    executed_at: string | null;
    created_at: string;
};

export type BackupSummary = {
    total: number;
    completed: number;
    failed: number;
    running: number;
    total_size_bytes: number;
    retention_days: number;
    last_backup_at: string | null;
    next_scheduled_at: string | null;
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
