import { index as budgetIndex } from '@/actions/App/Http/Controllers/BudgetController';
import { safeInternalPath, scopedWeddingId } from '@/lib/event-scope';
import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import type { NavigationContext } from '@/types/navigation';
import type { DashboardLinks } from './dashboard-view';

export function resolveDashboardLinks(context: NavigationContext | null | undefined): DashboardLinks {
    const empty: DashboardLinks = { checklist: null, budget: null, events: null, guests: null, rsvps: null };
    const id = scopedWeddingId(context);
    if (!id || !context) return empty;
    const base = `/weddings/${id}`;
    const exact = (value: unknown, expected: string): string | null => {
        const path = safeInternalPath(value);
        return path === expected && !/[\u0000-\u001f\u007f]/.test(path) ? path : null;
    };
    if (!exact(context.dashboardTarget, base)) return empty;
    return { checklist: exact(context.checklistTarget, `${base}/checklists`), budget: withStringRouteIds(budgetIndex.url)({ wedding: id }), events: exact(context.eventsTarget, `${base}/events`), guests: exact(context.guestsTarget, `${base}/guests`), rsvps: exact(context.rsvpsTarget, `${base}/rsvps`) };
}
