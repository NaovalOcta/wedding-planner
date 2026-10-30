import { Link, usePage } from '@inertiajs/react';
import {
    CalendarClock,
    CalendarDays,
    CalendarRange,
    CheckCircle,
    ChevronRight,
    DollarSign,
    Info,
    LayoutGrid,
    ListCheck,
    ListChecks,
    ListTodo,
    Settings,
    User,
    UserCheck,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import AppLogoIcon from '@/components/app-logo-icon';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarTrigger,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as invitedIndex } from '@/routes/invited-projects';
import { show as weddingShow } from '@/routes/weddings';
import { index as checklistIndex } from '@/routes/weddings/checklists';
import { show as informationShow } from '@/routes/weddings/information';
import { create as onboardingCreate } from '@/routes/weddings/onboarding';
import { index as taskIndex } from '@/routes/weddings/tasks';
import type { WeddingContext } from '@/types/project/checklist-task';
import type { NavItem } from '@/types';

// const footerNavItems: NavItem[] = [
//   {
//     title: 'Swetting',
//     href: 'https://github.com/laravel/react-starter-kit',
//     icon: FolderGit2,
//   },
//   {
//     title: 'Documentation',
//     href: 'https://laravel.com/docs/starter-kits#react',
//     icon: BookOpen,
//   },
// ];

export function AppSidebar() {
    const page = usePage<{
        wedding?: WeddingContext;
        navigationWedding?: WeddingContext | null;
    }>();
    const wedding =
        page.props.wedding ??
        (page.component.startsWith('settings/')
            ? page.props.navigationWedding
            : null);
    const isOnboarding = page.component === 'weddings/onboarding';
    const entry = page.props.auth.navigationEntry;
    const home = isOnboarding
        ? onboardingCreate()
        : entry === 'owner'
          ? dashboard()
          : wedding
            ? weddingShow(wedding.id)
            : entry === 'member'
              ? invitedIndex()
              : dashboard();
    const prefetchHome = !isOnboarding && !!wedding && entry !== 'owner';
    const { open } = useSidebar();
    const isChecklist =
        page.url.includes('/checklists') || page.url.includes('/tasks');
    const mainNavItems: NavItem[] = [
        {
            title: isOnboarding ? 'Pengaturan Wedding' : 'Dashboard',
            href: home,
            icon: LayoutGrid,
            prefetch: prefetchHome,
        },
        ...(wedding
            ? [
                  {
                      title: 'Wedding Information',
                      href: informationShow(wedding.id),
                      icon: Info,
                  },
                  {
                      title: 'Checklist',
                      href: checklistIndex(wedding.id),
                      icon: ListChecks,
                  },
                  {
                      title: 'Task',
                      href: taskIndex(wedding.id),
                      icon: ListTodo,
                  },
              ]
            : []),
    ];
    const groups = [
        {
            title: 'Planning',
            icon: CalendarRange,
            active: isChecklist,
            items: [
                {
                    title: 'Checklist',
                    icon: ListCheck,
                    href: wedding ? checklistIndex(wedding.id) : null,
                    active: isChecklist,
                },
                {
                    title: 'Budget',
                    icon: DollarSign,
                    href: null,
                    active: false,
                },
                { title: 'Vendor', icon: Users, href: null, active: false },
                {
                    title: 'Appointment',
                    icon: CalendarClock,
                    href: null,
                    active: false,
                },
                {
                    title: 'Event',
                    icon: CalendarDays,
                    href: null,
                    active: false,
                },
            ],
        },
        {
            title: 'Guest',
            icon: UserCheck,
            active: false,
            items: [
                { title: 'Guest', icon: User, href: null, active: false },
                { title: 'RSVP', icon: CheckCircle, href: null, active: false },
                {
                    title: 'RSVP Setting',
                    icon: Settings,
                    href: null,
                    active: false,
                },
            ],
        },
    ];
    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className={
                wedding ? 'border-border border-r-2 shadow-sm' : undefined
            }
        >
            {wedding ? (
                <div
                    className={`${open ? '' : 'p-2'} flex items-center justify-between`}
                >
                    {open && (
                        <SidebarHeader className="overflow-hidden">
                            <SidebarMenu>
                                <SidebarMenuItem>
                                    <SidebarMenuButton size="lg" asChild>
                                        <Link
                                            href={weddingShow(wedding.id)}
                                            aria-label="Dashboard"
                                        >
                                            <div className="flex items-center">
                                                <div className="flex size-10 items-center justify-center overflow-hidden">
                                                    <AppLogoIcon size="sm" />
                                                </div>
                                                <div className="ml-1 grid text-left">
                                                    <span className="text-base font-semibold">
                                                        Eternia
                                                    </span>
                                                    <span className="text-muted-foreground text-xs">
                                                        Wedding Planner
                                                    </span>
                                                </div>
                                            </div>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            </SidebarMenu>
                        </SidebarHeader>
                    )}
                    <SidebarTrigger
                        className={`${open ? 'mr-1 -ml-1' : 'mx-auto'} hidden md:flex`}
                    />
                </div>
            ) : (
                <>
                    <SidebarHeader>
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton size="lg" asChild>
                                    <Link
                                        href={home}
                                        prefetch={prefetchHome}
                                        aria-label={
                                            isOnboarding
                                                ? 'Pengaturan Wedding'
                                                : 'Dashboard'
                                        }
                                    >
                                        <AppLogo />
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarHeader>
                </>
            )}

            <SidebarContent>
                {wedding ? (
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>Menu Panel</SidebarGroupLabel>
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton
                                    asChild
                                    isActive={
                                        page.url.split('?')[0] ===
                                        weddingShow.url(wedding.id)
                                    }
                                    tooltip={{ children: 'Dashboard' }}
                                >
                                    <Link href={weddingShow(wedding.id)}>
                                        <LayoutGrid />
                                        <span>Dashboard</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                            {groups.map((group) => (
                                <Collapsible
                                    key={group.title}
                                    asChild
                                    defaultOpen={group.active}
                                    className="group/collapsible"
                                >
                                    <SidebarMenuItem>
                                        <CollapsibleTrigger asChild>
                                            <SidebarMenuButton
                                                tooltip={{
                                                    children: group.title,
                                                }}
                                                isActive={group.active}
                                            >
                                                <group.icon />
                                                <span>{group.title}</span>
                                                <ChevronRight className="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                                            </SidebarMenuButton>
                                        </CollapsibleTrigger>
                                        <CollapsibleContent>
                                            <SidebarMenuSub>
                                                {group.items.map((item) => (
                                                    <SidebarMenuSubItem
                                                        key={item.title}
                                                    >
                                                        <SidebarMenuSubButton
                                                            asChild
                                                            isActive={
                                                                item.active
                                                            }
                                                        >
                                                            {item.href ? (
                                                                <Link
                                                                    href={
                                                                        item.href
                                                                    }
                                                                >
                                                                    <item.icon />
                                                                    <span>
                                                                        {
                                                                            item.title
                                                                        }
                                                                    </span>
                                                                </Link>
                                                            ) : (
                                                                <span
                                                                    aria-disabled="true"
                                                                    title="Belum tersedia"
                                                                >
                                                                    <item.icon />
                                                                    <span>
                                                                        {
                                                                            item.title
                                                                        }
                                                                    </span>
                                                                </span>
                                                            )}
                                                        </SidebarMenuSubButton>
                                                    </SidebarMenuSubItem>
                                                ))}
                                            </SidebarMenuSub>
                                        </CollapsibleContent>
                                    </SidebarMenuItem>
                                </Collapsible>
                            ))}
                        </SidebarMenu>
                    </SidebarGroup>
                ) : (
                    <NavMain items={mainNavItems} />
                )}
            </SidebarContent>

            {/* TODO: Implement Footer Navigation */}
            <SidebarFooter>
                {wedding && (
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip={{ children: 'Wedding Information' }}
                                isActive={page.url.includes('/information')}
                            >
                                <Link href={informationShow(wedding.id)}>
                                    <Info />
                                    <span>Wedding Information</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
                {/* <NavFooter items={footerNavItems} className="mt-auto" /> */}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
