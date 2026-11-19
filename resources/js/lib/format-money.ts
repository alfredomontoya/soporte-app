export function formatMoney(value: string | null, currency: string): string {
    if (value === null) {
        return 'Consultar precio';
    }

    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        return 'Consultar precio';
    }

    try {
        return new Intl.NumberFormat('es-BO', {
            style: 'currency',
            currency,
            minimumFractionDigits: 2,
        }).format(amount);
    } catch {
        return `${currency} ${amount.toFixed(2)}`;
    }
}
