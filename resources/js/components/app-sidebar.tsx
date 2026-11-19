import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarDays,
    ClipboardList,
    DatabaseBackup,
    LayoutGrid,
    MessageSquare,
    UserRoundCheck,
    Users,
    Wrench,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as agendaIndex } from '@/routes/agenda';
import { index as inboxIndex } from '@/routes/inbox';
import { index as branchesIndex } from '@/routes/admin/branches';
import { index as backupsIndex } from '@/routes/admin/backups';
import { index as customersIndex } from '@/routes/admin/customers';
import { index as techniciansIndex } from '@/routes/admin/technicians';
import { index as usersIndex } from '@/routes/admin/users';
import { index as requestsIndex } from '@/routes/requests';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage().props;
    const permissions = auth.permissions ?? [];
    const can = (permission: string) => permissions.includes(permission);

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
    ];

    if (
        can('manage requests') ||
        can('view assigned requests') ||
        can('view own requests')
    ) {
        mainNavItems.push({
            title: 'Solicitudes',
            href: requestsIndex(),
            icon: ClipboardList,
        });
    }

    if (
        can('manage requests') ||
        can('view schedule') ||
        can('view assigned requests')
    ) {
        mainNavItems.push({
            title: 'Agenda',
            href: agendaIndex(),
            icon: CalendarDays,
        });
    }

    if (can('view conversations') || can('respond assigned conversations')) {
        mainNavItems.push({
            title: 'Bandeja',
            href: inboxIndex(),
            icon: MessageSquare,
        });
    }

    const administrationNavItems: NavItem[] = [];

    if (can('manage users')) {
        administrationNavItems.push({
            title: 'Usuarios',
            href: usersIndex(),
            icon: Users,
        });
    }

    if (can('manage customers')) {
        administrationNavItems.push({
            title: 'Clientes',
            href: customersIndex(),
            icon: UserRoundCheck,
        });
    }

    if (can('manage technicians')) {
        administrationNavItems.push({
            title: 'Técnicos',
            href: techniciansIndex(),
            icon: Wrench,
        });
    }

    if (can('manage branches')) {
        administrationNavItems.push({
            title: 'Sucursales',
            href: branchesIndex(),
            icon: Building2,
        });
    }

    if (can('manage backups')) {
        administrationNavItems.push({
            title: 'Respaldos',
            href: backupsIndex(),
            icon: DatabaseBackup,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} label="Operación" />
                <NavMain
                    items={administrationNavItems}
                    label="Administración"
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
