import { Link, usePage } from '@inertiajs/react';
import { Link as LucLink, FolderClosed } from 'lucide-react';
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
import { invited_projects as member_invited_projects } from "@/routes/member";
import type { NavItem } from '@/types';

export function ProjectSidebar() {
  {/* Membuat AppLogo hanya muncul ketika sidebar sedang terbuka. */ }
  const { open } = useSidebar();
  const { url } = usePage();

  const mainNavItems: NavItem[] = [
    {
      title: 'Invited Project',
      href: member_invited_projects(),
      icon: LucLink,
      isActive: url.startsWith('/member/invited-projects'),
    },
  ];

  return (
    <Sidebar collapsible="icon" variant="inset" className="border-r-2 border-border shadow-sm">
      <div className={`${open ? "" : "p-2"} flex items-center justify-between`}>
        {/* SidebarHeader hanya tampil jika sidebar sedang terbuka */}
        {open && (
          <SidebarHeader className="overflow-hidden">
            <SidebarMenu>
              <SidebarMenuItem>
                <SidebarMenuButton variant="muted" size="lg" className="hidden md:flex" asChild>
                  <Link href={member_invited_projects()} prefetch>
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
        <NavMain items={mainNavItems} open={open} />
      </SidebarContent>
      {/* TODO: Implement Footer Navigation */}
      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
    </Sidebar>
  );
}