import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid } from 'lucide-react';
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
import { manage_project } from '@/routes';
import type { NavItem } from '@/types';

export function ProjectSidebar() {
  {/* Membuat AppLogo hanya muncul ketika sidebar sedang terbuka. */ }
  const { open } = useSidebar();
  const { url } = usePage();

  const mainNavItems: NavItem[] = [
    {
      title: 'Manage Project',
      href: manage_project(),
      icon: LayoutGrid,
      isActive: url.startsWith('/manage-projects'),
    },
  ];

  return (
    <Sidebar collapsible="icon" variant="inset" className="border-2 border-border shadow-sm">
      <div className={`${open ? "" : "p-2"} flex items-center justify-between`}>
        {/* SidebarHeader hanya tampil jika sidebar sedang terbuka */}
        {open && (
          <SidebarHeader className="overflow-hidden">
            <SidebarMenu>
              <SidebarMenuItem>
                <SidebarMenuButton variant="muted" size="lg" asChild>
                  <Link href={manage_project()} prefetch>
                    <AppLogo />
                  </Link>
                </SidebarMenuButton>
              </SidebarMenuItem>
            </SidebarMenu>
          </SidebarHeader>
        )}
        {/* SidebarTrigger tetap dirender di luar kondisi agar selalu muncul */}
        <SidebarTrigger className={`${open ? "-ml-1 mr-1" : "mx-auto"} hidden sm:flex`} />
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