import { AppContent } from '@/components/project/app-content';
import { AppShell } from '@/components/project/app-shell';
import { AppSidebar } from '@/components/project/app-sidebar';
import { AppSidebarHeader } from '@/components/project/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
  children,
  breadcrumbs = [],
}: AppLayoutProps) {
  return (
    <AppShell variant="sidebar">
      <AppSidebar />
      <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
        {/* Sidebar Header Aktif */}
        <AppSidebarHeader breadcrumbs={breadcrumbs} />
        {children}
      </AppContent>
    </AppShell>
  );
}