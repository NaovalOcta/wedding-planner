import { AppContent } from '@/components/project/app-content';
import { AppShell } from '@/components/project/app-shell';
import { AppSidebarHeader } from '@/components/project/app-sidebar-header';
import { ProjectSidebar } from '@/components/invited_projects/project-sidebar';
import type { AppLayoutProps } from '@/types';

export default function ProjectSidebarLayout({
  children,
  // breadcrumbs = [],
}: AppLayoutProps) {
  return (
    <AppShell variant="sidebar">
      <ProjectSidebar />
      <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
        {/* <AppSidebarHeader breadcrumbs={breadcrumbs} /> */}
        {children}
      </AppContent>
    </AppShell>
  );
}
