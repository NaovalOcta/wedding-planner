import WeddingSummaryCard from './wedding-summary-card';
import PlanningProgressCard from './planning-progress-card';
import BudgetSummaryCard from './budget-summary-card';
import UpcomingActivitiesCard from './upcoming-activities-card';
import GuestSummaryCard from './guest-summary-card';
import type { DashboardLinks, DashboardView } from './dashboard-view';

export default function DashboardOverview({ view, links }: { view: DashboardView; links: DashboardLinks }) {
    return <div className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
        <div className="flex flex-col items-start justify-between gap-5 text-start lg:flex-row"><div><h1 className="text-3xl font-semibold text-foreground">Dashboard Overview</h1><p className="text-muted-foreground">Lihat ringkasan project pernikahan Anda</p></div></div>
        <WeddingSummaryCard state={view.wedding} />
        <div className="grid min-w-0 grid-cols-1 gap-6 lg:grid-cols-2"><div className="flex min-w-0 flex-col gap-6"><PlanningProgressCard state={view.planning} href={view.planning.state === 'unavailable' ? null : links.checklist} /><BudgetSummaryCard state={view.budget} href={view.budget.state === 'unavailable' ? null : links.budget} /></div><div className="flex min-w-0 flex-col gap-6"><UpcomingActivitiesCard state={view.activities} href={view.activities.state !== 'unavailable' && view.activities.sources.includes('event') ? links.events : null} /><GuestSummaryCard state={view.guests} guestHref={view.guests.state === 'unavailable' ? null : links.guests} rsvpHref={view.guests.state === 'unavailable' ? null : links.rsvps} /></div></div>
    </div>;
}
