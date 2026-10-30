import { Link, usePage } from '@inertiajs/react';
import { Info, LayoutGrid, ListChecks, ListTodo, Wallet } from 'lucide-react';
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
import { index as invitedIndex } from '@/routes/invited-projects';
import { show as weddingShow } from '@/routes/weddings';
import { index as checklistIndex } from '@/routes/weddings/checklists';
import { show as informationShow } from '@/routes/weddings/information';
import { create as onboardingCreate } from '@/routes/weddings/onboarding';
import { index as taskIndex } from '@/routes/weddings/tasks';
import { index as budgetIndex } from '@/routes/weddings/budgets';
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
    const page = usePage<{ wedding?: WeddingContext }>();
    const { wedding } = page.props;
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
                  {
                      title: 'Budget Management',
                      href: budgetIndex(wedding.id),
                      icon: Wallet,
                  },
              ]
            : []),
    ];
    return (
        <Sidebar collapsible="icon" variant="inset">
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

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            {/* TODO: Implement Footer Navigation */}
            <SidebarFooter>
                {/* <NavFooter items={footerNavItems} className="mt-auto" /> */}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
