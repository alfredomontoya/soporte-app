import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { PaginationMeta } from '@/types/admin';

export function DataPagination({
    meta,
    onPageChange,
    disabled = false,
}: {
    meta: PaginationMeta | null;
    onPageChange: (page: number) => void;
    disabled?: boolean;
}) {
    if (meta === null) {
        return null;
    }

    const from = meta.from ?? 0;
    const to = meta.to ?? 0;

    return (
        <div className="flex flex-col gap-3 border-t px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm text-muted-foreground">
                {meta.total === 0
                    ? 'Sin resultados'
                    : `Mostrando ${from}–${to} de ${meta.total}`}
            </p>
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled || meta.current_page <= 1}
                    onClick={() => onPageChange(meta.current_page - 1)}
                >
                    <ChevronLeft />
                    Anterior
                </Button>
                <span className="text-sm text-muted-foreground">
                    Página {meta.current_page} de {Math.max(meta.last_page, 1)}
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled || meta.current_page >= meta.last_page}
                    onClick={() => onPageChange(meta.current_page + 1)}
                >
                    Siguiente
                    <ChevronRight />
                </Button>
            </div>
        </div>
    );
}
