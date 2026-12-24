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
import { matchesNavigationPath } from '@/hooks/use-current-url';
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
    const { open, isMobile } = useSidebar();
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
    const checklistTarget = navigationContext?.checklistTarget ?? undefined;
    const budgetTarget = budgetWeddingId ? withStringRouteIds(budgetIndex.url)({ wedding: budgetWeddingId }) : undefined;
    const vendorTarget = budgetWeddingId ? withStringRouteIds(vendorIndex.url)({ wedding: budgetWeddingId }) : undefined;
    const appointmentTarget = budgetWeddingId ? withStringRouteIds(appointmentIndex.url)({ wedding: budgetWeddingId }) : undefined;
    const eventTarget = navigationContext?.eventsTarget ?? undefined;
    const activeUnder = (path?: string) => path !== undefined && matchesNavigationPath(path, url, true);
    const expanded = open || isMobile;

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboardTarget,
            icon: LayoutGrid,
            isActive: matchesNavigationPath(dashboardTarget, url),
        },

        // Category 1: Planning
        {
            title: 'Planning',
            icon: CalendarRange,
            items: [
                {
                    title: 'Checklist',
                    href: checklistTarget,
                    disabled: !checklistTarget,
                    icon: ListCheck,
                    isActive: activeUnder(checklistTarget) || activeUnder(`${dashboardTarget}/tasks`),
                },
                {
                    title: 'Budget',
                    href: budgetTarget,
                    disabled: !budgetWeddingId,
                    icon: DollarSignIcon,
                    isActive: activeUnder(budgetTarget),
                },
                {
                    title: 'Vendor',
                    href: vendorTarget,
                    disabled: !budgetWeddingId,
                    icon: Users,
                    isActive: activeUnder(vendorTarget),
                },
                {
                    title: 'Appointment',
                    href: appointmentTarget,
                    disabled: !budgetWeddingId,
                    icon: CalendarClock,
                    isActive: activeUnder(appointmentTarget) || activeUnder(`${dashboardTarget}/recurrence-groups`),
                },
                {
                    title: 'Event',
                    href: eventTarget,
                    disabled: !eventTarget,
                    icon: CalendarDays,
                    isActive: activeUnder(eventTarget),
                },
            ],
        },
        // Category 2: Guest
        {
            title: 'Guest',
            icon: UserCheck,
            items: [
                {
                    title: 'Guest',
                    href: guestTarget,
                    disabled: !guestTarget,
                    icon: User,
                    isActive: activeUnder(guestTarget),
                },
                {
                    title: 'RSVP',
                    href: rsvpTarget,
                    disabled: !rsvpTarget,
                    icon: CheckCircle,
                    isActive: activeUnder(rsvpTarget),
                },
                {
                    title: 'RSVP Setting',
                    href: rsvpSettingTarget,
                    disabled: !rsvpSettingTarget,
                    icon: Settings,
                    isActive: activeUnder(rsvpSettingTarget),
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
                className={`${expanded ? '' : 'p-2'} flex min-w-0 items-center justify-between`}
            >
                {expanded && (
                    <SidebarHeader className={isMobile ? 'min-w-0 flex-1 pr-10' : 'min-w-0 flex-1'}>
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton
                                    variant="muted"
                                    size="lg"
                                    asChild
                                >
                                    <Link href={dashboardTarget} aria-label="Dashboard Wedding">
                                        <AppLogo sidebar />
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarHeader>
                )}
                {!isMobile && (
                    <SidebarTrigger
                        className={`${open ? 'mr-2' : 'mx-auto'} hidden shrink-0 md:flex`}
                    />
                )}
            </div>
            <SidebarContent>
                <NavMain key={dashboardTarget} items={mainNavItems} flattenGroups={!expanded} />
            </SidebarContent>
            {/* TODO: Implement Footer Navigation */}
            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
