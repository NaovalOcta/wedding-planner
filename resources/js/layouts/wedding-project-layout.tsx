import ProjectSidebarLayout from '@/layouts/wedding_project/project-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function WeddingProjectLayout({
  breadcrumbs = [], // Automatic from system
  children,         // Automatic from system
}: {
  breadcrumbs?: BreadcrumbItem[];
  children: React.ReactNode;
}) {
  return (
    <ProjectSidebarLayout breadcrumbs={breadcrumbs}>
      {children}
    </ProjectSidebarLayout>
  );
}
