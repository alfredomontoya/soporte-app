const dateFormatter = new Intl.DateTimeFormat('es-BO', {
    dateStyle: 'medium',
});

const dateTimeFormatter = new Intl.DateTimeFormat('es-BO', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const timeFormatter = new Intl.DateTimeFormat('es-BO', {
    hour: '2-digit',
    minute: '2-digit',
});

export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return dateFormatter.format(new Date(value));
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return dateTimeFormatter.format(new Date(value));
}

export function formatTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return timeFormatter.format(new Date(value));
}

export function formatMoney(
    value: string | number | null | undefined,
    currency = 'BOB',
): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('es-BO', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(Number(value));
}
