import type { Auth } from '@/types/auth';
import type { AppNotification } from '@/types/inbox';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            notifications: {
                unread_count: number;
                items: AppNotification[];
            };
            [key: string]: unknown;
        };
    }
}
