import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, LogOut } from 'lucide-react';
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
  SidebarTrigger,
  useSidebar,
} from '@/components/ui/sidebar';
import type { NavItem } from '@/types';
import { dashboard as project_dashboard } from '@/routes/project';
import { manage_project } from '@/routes/admin';

export function AppSidebar() {
  {/* Membuat AppLogo hanya muncul ketika sidebar sedang terbuka. */ }
  const { open } = useSidebar();
  const { url } = usePage();

  const mainNavItems: NavItem[] = [
    {
      title: 'Dashboard',
      href: project_dashboard({ role: "admin", id: '1' }),
      icon: LayoutGrid,
      isActive: url.includes('dashboard')
    }
  ];

  return (
    <Sidebar collapsible="icon" variant="inset" className="border-r-2 border-border shadow-sm">
      <div className={`${open ? "" : "p-2"} flex items-center justify-between`}>
        {/* SidebarHeader hanya tampil jika sidebar sedang terbuka */}
        {open && (
          <SidebarHeader className="overflow-hidden">
            <SidebarMenu>
              <SidebarMenuItem>
                <SidebarMenuButton variant="muted" size="lg" asChild>
                  <Link href={project_dashboard({ role: "admin", id: '1' })} prefetch>
                    <AppLogo />
                  </Link>
                </SidebarMenuButton>
              </SidebarMenuItem>
            </SidebarMenu>
          </SidebarHeader>
        )}
        {/* SidebarTrigger tetap dirender di luar kondisi agar selalu muncul */}
        <SidebarTrigger className={`${open ? "-ml-1 mr-1" : "mx-auto"} hidden md:flex`} />
      </div>
      <SidebarContent>
        <NavMain items={mainNavItems} />
      </SidebarContent>
      {/* TODO: Implement Footer Navigation */}
      <SidebarFooter>
        <SidebarMenuButton
          variant="default"
          size="lg"
          tooltip={{ children: "Leave Projects" }}
          asChild
          className="flex items-center text-center text-red-500 hover:text-red-600 hover:bg-red-200/80 overflow-hidden"
        >
          <Link href={manage_project()} prefetch>
            <LogOut className="focus:text-white" />
            {open && (
              <span>Leave Projects</span>
            )}
          </Link>
        </SidebarMenuButton>
        <NavUser />
      </SidebarFooter>
    </Sidebar>
  );
}