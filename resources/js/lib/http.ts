function readCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(
        new RegExp(`(?:^|;\\s*)${name}=([^;]*)`),
    );

    return match ? decodeURIComponent(match[1]) : null;
}

type JsonRequestOptions = {
    method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
    body?: unknown;
};

/**
 * Calls a JSON endpoint of the authenticated application. Laravel's web group
 * validates the CSRF token stored in the cookie, so mutations include it.
 */
export async function jsonRequest<T>(
    url: string,
    { method = 'GET', body }: JsonRequestOptions = {},
): Promise<T> {
    const csrf = readCookie('XSRF-TOKEN');
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body !== undefined
                ? { 'Content-Type': 'application/json' }
                : {}),
            ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return (await response.json()) as T;
}
