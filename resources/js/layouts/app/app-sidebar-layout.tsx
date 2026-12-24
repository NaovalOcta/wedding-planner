import { usePage } from '@inertiajs/react';
import { AppContent as AccountContent } from '@/components/app-content';
import { AppShell as AccountShell } from '@/components/app-shell';
import { AppSidebar as AccountSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { AppContent } from '@/components/project/app-content';
import { AppShell } from '@/components/project/app-shell';
import { AppSidebar } from '@/components/project/app-sidebar';
import { SidebarTrigger } from '@/components/ui/sidebar';
// import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
  children,
  breadcrumbs = [],
}: AppLayoutProps) {
  const context = usePage().props.navigationContext;
  if (context?.state !== 'ready' || context.origin !== 'wedding-dashboard') {
    return (
      <AccountShell variant="sidebar">
        <AccountSidebar />
        <AccountContent variant="sidebar" tabIndex={-1} className="min-w-0 overflow-x-clip">
          <AppSidebarHeader breadcrumbs={breadcrumbs} />
          {children}
        </AccountContent>
      </AccountShell>
    );
  }
  return (
    <AppShell variant="sidebar">
      <AppSidebar />
      <AppContent variant="sidebar" tabIndex={-1} className="min-w-0 overflow-x-clip">
        <header className="border-border flex items-center border-b px-4 py-2 md:hidden">
          <SidebarTrigger className="size-11" />
        </header>
        {children}
      </AppContent>
    </AppShell>
  );
}
