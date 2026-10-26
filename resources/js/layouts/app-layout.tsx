import { DrawerFormProvider } from '@/hooks/use-drawer-form';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { BreadcrumbItem } from '@/types';

export default function AppLayout({
    breadcrumbs = [], // Automatic from system
    children, // Automatic from system
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs}>
            <DrawerFormProvider>{children}</DrawerFormProvider>
        </AppLayoutTemplate>
    );
}
