import { useCallback, useEffect, useState } from 'react';
import type { Paginated } from '@/types/admin';

export type ApiQuery = Record<
    string,
    string | number | boolean | null | undefined
>;

type ApiListState<T> = {
    data: Paginated<T> | null;
    loading: boolean;
    error: string | null;
};

/**
 * Loads a paginated JSON endpoint and refreshes it when the query changes.
 * GET requests are read-only, so they do not need the CSRF token.
 */
export function useApiList<T>(
    url: string,
    query: ApiQuery,
): ApiListState<T> & { reload: () => void } {
    const key = JSON.stringify(query);
    const [version, setVersion] = useState(0);
    const [state, setState] = useState<ApiListState<T>>({
        data: null,
        loading: true,
        error: null,
    });

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams();
        const entries = Object.entries(JSON.parse(key) as ApiQuery);

        for (const [name, value] of entries) {
            if (value === null || value === undefined || value === '') {
                continue;
            }

            params.set(name, String(value));
        }

        const search = params.toString();
        const target = search === '' ? url : `${url}?${search}`;

        setState((current) => ({ ...current, loading: true, error: null }));

        fetch(target, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                return (await response.json()) as Paginated<T>;
            })
            .then((data) => setState({ data, loading: false, error: null }))
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setState({
                    data: null,
                    loading: false,
                    error: 'No se pudieron cargar los datos.',
                });
            });

        return () => controller.abort();
    }, [url, key, version]);

    const reload = useCallback(() => setVersion((current) => current + 1), []);

    return { ...state, reload };
}

/**
 * Loads a non-paginated JSON endpoint (for example the catalog categories).
 */
export function useApiResource<T>(url: string): {
    data: T | null;
    loading: boolean;
    error: string | null;
    reload: () => void;
} {
    const [version, setVersion] = useState(0);
    const [state, setState] = useState<{
        data: T | null;
        loading: boolean;
        error: string | null;
    }>({ data: null, loading: true, error: null });

    useEffect(() => {
        const controller = new AbortController();

        setState((current) => ({ ...current, loading: true, error: null }));

        fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                return (await response.json()) as T;
            })
            .then((data) => setState({ data, loading: false, error: null }))
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setState({
                    data: null,
                    loading: false,
                    error: 'No se pudieron cargar los datos.',
                });
            });

        return () => controller.abort();
    }, [url, version]);

    const reload = useCallback(() => setVersion((current) => current + 1), []);

    return { ...state, reload };
}
