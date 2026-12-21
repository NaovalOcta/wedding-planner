import { Head, usePage } from '@inertiajs/react';
import DashboardOverview from '@/components/project/dashboard/dashboard-overview';
import { resolveDashboardLinks } from '@/components/project/dashboard/dashboard-navigation';
import type { DashboardView } from '@/components/project/dashboard/dashboard-view';

const unavailable = { state: 'unavailable' } as const;
const view: DashboardView = { wedding: unavailable, planning: unavailable, budget: unavailable, activities: unavailable, guests: unavailable };

export default function Dashboard() {
    const { props } = usePage<{ dashboard?: DashboardView }>();
    return <><Head title="Wedding Dashboard" /><DashboardOverview view={props.dashboard ?? view} links={resolveDashboardLinks(props.navigationContext)} /></>;
}
