import { Head, usePage } from '@inertiajs/react';
import WeddingSummaryCard from './component/wedding-summary-card';
import PlanningProgressCard from './component/planning-progress-card';
import BudgetSummaryCard from './component/budget-summary-card';
import UpcomingActivitiesCard from './component/upcoming-activities-card';
import GuestSummaryCard from './component/guest-summary-card';
import { projectDummyData } from '@/dummy_data/wedding_project';
import { checklistDummy } from '@/dummy_data/checklist';
import { budgetDummy } from '@/dummy_data/budget';
import { eventDummy } from '@/dummy_data/event';
import { guestDummy } from '@/dummy_data/guest';
import { rsvpDummy } from '@/dummy_data/rsvp';

import {
  checklist as manageChecklistRoute,
  budget as manageBudgetRoute,
  event as manageEventRoute,
  guest as manageGuestRoute,
  rsvp as manageRsvpRoute,
} from '@/routes/project';

import { WeddingProjectItem } from '@/types/wedding-projects';
import { ChecklistItem } from '@/types/project/checklist';
import { BudgetItem } from '@/types/project/budget';
import { EventItem } from '@/types/project/event';
import { GuestItem } from '@/types/project/guest';
import { RsvpItem } from '@/types/project/rsvp';

type DashboardProps = {
  role?: string;
  id?: string | number;
  project?: WeddingProjectItem;
  checklists?: ChecklistItem[];
  budgets?: BudgetItem[];
  events?: EventItem[];
  guests?: GuestItem[];
  rsvps?: RsvpItem[];
}

export default function DashboardManage(props: DashboardProps) {
  // Get url from usePage
  const { url } = usePage();
  // Role & Project ID detection
  const currentRole = props.role || (url.includes('member') ? 'member' : 'admin');
  const currentId = props.id || 0;

  // Get Data from Props (If not exists, fallback to Dummy Data)
  const activeProject = props.project || projectDummyData[0];
  const activeChecklists = props.checklists || checklistDummy;
  const activeBudgets = props.budgets || budgetDummy;
  const activeEvents = props.events || eventDummy;
  const activeGuests = props.guests || guestDummy;
  const activeRsvps = props.rsvps || rsvpDummy;

  // Route URL
  const checklistUrl = manageChecklistRoute({ role: currentRole, id: currentId }).url;
  const budgetUrl = manageBudgetRoute({ role: currentRole, id: currentId }).url;
  const eventUrl = manageEventRoute({ role: currentRole, id: currentId }).url;
  const guestUrl = manageGuestRoute({ role: currentRole, id: currentId }).url;
  const rsvpUrl = manageRsvpRoute({ role: currentRole, id: currentId }).url;

  return (
    <>
      <Head title="Wedding Dashboard" />
      <div className="w-full max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 gap-6 flex flex-1 flex-col    ">
        {/* Header Section */}
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Dashboard Overview</h1>
            <p className="text-muted-foreground">Lihat ringkasan project pernikahan Anda</p>
          </div>
        </div>
        {/* Wedding Summary */}
        <WeddingSummaryCard project={activeProject} />
        {/* 2x2 Grid Layout */}
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
          {/* Left Column */}
          <div className="flex flex-col gap-6">
            {/* Planning Progress */}
            <PlanningProgressCard
              checklists={activeChecklists}
              checklistRouteUrl={checklistUrl}
            />
            {/* Budget Summary */}
            <BudgetSummaryCard
              budgets={activeBudgets}
              budgetRouteUrl={budgetUrl}
            />
          </div>
          {/* Right Column */}
          <div className="flex flex-col gap-6">
            {/* Upcoming Activities (Event) */}
            <UpcomingActivitiesCard
              events={activeEvents}
              eventRouteUrl={eventUrl}
            />
            {/* Guest & RSVP Summary */}
            <GuestSummaryCard
              guests={activeGuests}
              rsvps={activeRsvps}
              guestRouteUrl={guestUrl}
              rsvpRouteUrl={rsvpUrl}
            />
          </div>
        </div>
      </div>
    </>
  );
}

// Dashboard.layout = {
//   breadcrumbs: [
//     {
//       title: 'Dashboard',
//       href: project_dashboard({ role: window.location.pathname.includes('/admin') ? 'admin' : 'member', id: "1" }),
//     },
//   ],
// };
