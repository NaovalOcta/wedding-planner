import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { index as appointmentIndex } from '@/actions/App/Http/Controllers/AppointmentController';
import { index as budgetIndex } from '@/actions/App/Http/Controllers/BudgetController';
import { index as vendorIndex } from '@/actions/App/Http/Controllers/WeddingVendorController';
import { Link, usePage } from '@inertiajs/react';
import {
    LayoutGrid,
    ListCheck,
    DollarSignIcon,
    Users,
    CalendarClock,
    User,
    CalendarDays,
    CheckCircle,
    Settings,
    CalendarRange,
    UserCheck,
} from 'lucide-react';
import AppLogo from '@/components/project/app-logo';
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
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';

export function AppSidebar() {
    {
        /* Membuat AppLogo hanya muncul ketika sidebar sedang terbuka. */
    }
    const { open } = useSidebar();
    const { url, props } = usePage();
    const dashboardTarget = props.navigationContext?.dashboardTarget;
    if (!dashboardTarget) {
        return null;
    }

    const navigationContext = props.navigationContext;
    const budgetWeddingId =
        navigationContext?.state === 'ready'
            ? navigationContext.weddingId
            : null;
    const guestTarget = navigationContext?.guestsTarget ?? undefined;
    const rsvpTarget = navigationContext?.rsvpsTarget ?? undefined;
    const rsvpSettingTarget = navigationContext?.rsvpSettingsTarget ?? undefined;

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboardTarget,
            icon: LayoutGrid,
            isActive: url.split('?')[0] === dashboardTarget,
        },

        // Category 1: Planning
        {
            title: 'Planning',
            icon: CalendarRange,
            isActive: [
                'checklist',
                'budget',
                'vendor',
                'appointment',
                'event',
            ].some((path) => url.includes(path)),
            items: [
                {
                    title: 'Checklist',
                    href: props.navigationContext?.checklistTarget ?? undefined,
                    disabled: !props.navigationContext?.checklistTarget,
                    icon: ListCheck,
                    isActive: url.includes('checklist'),
                },
                {
                    title: 'Budget',
                    href: budgetWeddingId
                        ? withStringRouteIds(budgetIndex.url)({ wedding: budgetWeddingId })
                        : undefined,
                    disabled: !budgetWeddingId,
                    icon: DollarSignIcon,
                    isActive: url.includes('budget'),
                },
                {
                    title: 'Vendor',
                    href: budgetWeddingId
                        ? withStringRouteIds(vendorIndex.url)({ wedding: budgetWeddingId })
                        : undefined,
                    disabled: !budgetWeddingId,
                    icon: Users,
                    isActive: url.includes('vendor'),
                },
                {
                    title: 'Appointment',
                    href: budgetWeddingId ? withStringRouteIds(appointmentIndex.url)({ wedding: budgetWeddingId }) : undefined,
                    disabled: !budgetWeddingId,
                    icon: CalendarClock,
                    isActive: url.includes('appointment'),
                },
                {
                    title: 'Event',
                    href: navigationContext?.eventsTarget ?? undefined,
                    disabled: !navigationContext?.eventsTarget,
                    icon: CalendarDays,
                    isActive: url.includes('/events'),
                },
            ],
        },
        // Category 2: Guest
        {
            title: 'Guest',
            icon: UserCheck,
            isActive: ['/guests', '/rsvps', 'rsvp-settings'].some((path) =>
                url.includes(path),
            ),
            items: [
                {
                    title: 'Guest',
                    href: guestTarget,
                    disabled: !guestTarget,
                    icon: User,
                    isActive: url.includes('/guests'),
                },
                {
                    title: 'RSVP',
                    href: rsvpTarget,
                    disabled: !rsvpTarget,
                    icon: CheckCircle,
                    isActive: url.includes('/rsvps'),
                },
                {
                    title: 'RSVP Setting',
                    href: rsvpSettingTarget,
                    disabled: !rsvpSettingTarget,
                    icon: Settings,
                    isActive: url.includes('rsvp-settings'),
                },
            ],
        },
        // Category 3: Wedding Settings
        {
            title: 'Wedding Settings',
            icon: Settings,
            isActive: url.includes('/information'),
            items: [
                {
                    title: 'Wedding Information',
                    href: navigationContext?.informationTarget ?? undefined,
                    disabled: !navigationContext?.informationTarget,
                    icon: Settings,
                    isActive: url.includes('/information'),
                },
            ],
        },
    ];

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className="border-border border-r-2 shadow-sm"
        >
            <div
                className={`${open ? '' : 'p-2'} flex items-center justify-between`}
            >
                {/* SidebarHeader hanya tampil jika sidebar sedang terbuka */}
                {open && (
                    <SidebarHeader className="overflow-hidden">
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton
                                    variant="muted"
                                    size="lg"
                                    asChild
                                >
                                    <Link href={dashboardTarget}>
                                        <AppLogo />
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarHeader>
                )}
                {/* SidebarTrigger tetap dirender di luar kondisi agar selalu muncul */}
                <SidebarTrigger
                    className={`${open ? 'mr-1 -ml-1' : 'mx-auto'} hidden md:flex`}
                />
            </div>
            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>
            {/* TODO: Implement Footer Navigation */}
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
