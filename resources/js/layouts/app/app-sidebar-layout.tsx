import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';
import { usePage } from '@inertiajs/react';
import type { WeddingContext } from '@/types/project/checklist-task';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const page = usePage<{
        wedding?: WeddingContext;
        navigationWedding?: WeddingContext | null;
    }>();
    const weddingShell =
        !!page.props.wedding ||
        (page.component.startsWith('settings/') &&
            !!page.props.navigationWedding);
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className={`min-w-0 overflow-x-clip ${weddingShell ? 'md:peer-data-[variant=inset]:m-0' : ''}`}
            >
                <div className={weddingShell ? 'md:hidden' : undefined}>
                    <AppSidebarHeader breadcrumbs={breadcrumbs} />
                </div>
                {children}
            </AppContent>
        </AppShell>
    );
}
