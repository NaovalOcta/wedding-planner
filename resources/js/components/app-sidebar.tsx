import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, ListChecks, ListTodo } from 'lucide-react';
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
import { show as weddingShow } from '@/routes/weddings';
import { index as checklistIndex } from '@/routes/weddings/checklists';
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
    const { wedding } = usePage<{ wedding?: WeddingContext }>().props;
    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: wedding ? weddingShow(wedding.id) : dashboard(),
            icon: LayoutGrid,
        },
        ...(wedding
            ? [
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
