import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ListCheck, DollarSignIcon, Users, CalendarClock, User, CalendarDays, CheckCircle, Settings, CalendarRange, UserCheck } from 'lucide-react';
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
import type { Auth, NavItem } from '@/types';
import {
  dashboard as project_dashboard,
  checklist as manage_checklist,
  budget as manage_budget,
  vendor as manage_vendor,
  appointment as manage_appointment,
  guest as manage_guest,
  event as manage_event,
  rsvp as manage_rsvp,
  rsvp_settings as manage_rsvp_setting,
} from '@/routes/project';

export function AppSidebar() {
  // Get 'open' and 'isMobile' the sidebar property
  const { open, isMobile } = useSidebar();
  /**
   * Check condition whether:
   * 1. it is closed by user
   * 2. It is automatically closed (Sidebar ln. 180)
   */
  const isOpen = open && !isMobile;
  const { url } = usePage();
  const role = url.includes('member') ? 'member' : 'admin';
  const projectDummyId = 1;

  const mainNavItems: NavItem[] = [
    {
      title: 'Dashboard',
      href: project_dashboard({
        role: role,
        id: projectDummyId
      }),
      icon: LayoutGrid,
      isActive: url.includes('dashboard')
    },

    // Category 1: Planning
    {
      title: 'Planning',
      icon: CalendarRange,
      isActive: ['checklist', 'budget', 'vendor', 'appointment', 'event'].some((path) => url.includes(path)),
      items: [
        {
          title: 'Checklist',
          href: manage_checklist({ role, id: projectDummyId }),
          icon: ListCheck,
          isActive: url.includes('checklist'),
        },
        {
          title: 'Budget',
          href: manage_budget({ role, id: projectDummyId }),
          icon: DollarSignIcon,
          isActive: url.includes('budget'),
        },
        {
          title: 'Vendor',
          href: manage_vendor({ role, id: projectDummyId }),
          icon: Users,
          isActive: url.includes('vendor'),
        },
        {
          title: 'Appointment',
          href: manage_appointment({ role, id: projectDummyId }),
          icon: CalendarClock,
          isActive: url.includes('appointment'),
        },
        {
          title: 'Event',
          href: manage_event({ role, id: projectDummyId }),
          icon: CalendarDays,
          isActive: url.includes('event'),
        },
      ],
    },
    // Category 2: Guest
    {
      title: 'Guest',
      icon: UserCheck,
      isActive: ['guest', 'rsvp-manage', 'rsvp-setting'].some((path) => url.includes(path)),
      items: [
        {
          title: 'Guest',
          href: manage_guest({ role, id: projectDummyId }),
          icon: User,
          isActive: url.includes('guest'),
        },
        {
          title: 'RSVP',
          href: manage_rsvp({ role, id: projectDummyId }),
          icon: CheckCircle,
          isActive: url.includes('rsvp-manage'),
        },
        {
          title: 'RSVP Setting',
          href: manage_rsvp_setting({ role, id: projectDummyId }),
          icon: Settings,
          isActive: url.includes('rsvp-setting'),
        },
      ],
    },
  ];

  return (
    <Sidebar collapsible="icon" variant="inset" className="border-r-2 border-border shadow-sm">
      <div className={`${open ? "" : "p-2"} flex items-center justify-between`}>
        {open && (
          <SidebarHeader className="overflow-hidden">
            <SidebarMenu>
              <SidebarMenuItem>
                <SidebarMenuButton variant="muted" size="lg" className="hidden md:flex" asChild>
                  <Link href={project_dashboard({ role: "admin", id: '1' })} prefetch>
                    <AppLogo />
                  </Link>
                </SidebarMenuButton>
              </SidebarMenuItem>
            </SidebarMenu>
          </SidebarHeader>
        )}
        <SidebarTrigger className={`${open ? "-ml-1 mr-1" : "mx-auto"} hidden md:flex`} />
      </div>
      <SidebarContent>
        <NavMain items={mainNavItems} open={isOpen} />
      </SidebarContent>
      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
    </Sidebar>
  );
}