import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href?: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    disabled?: boolean;
    items?: NavItem[];
};

export type NavigationContext = {
    state:
        | 'ready'
        | 'none'
        | 'invalid'
        | 'unavailable'
        | 'onboarding-required'
        | 'integrity-review';
    origin: 'wedding-dashboard' | 'invited-projects' | 'account';
    weddingId: string | null;
    dashboardTarget: string | null;
    checklistTarget: string | null;
    returnTarget: string | null;
    fallbackTarget: string | null;
    /** Exact-string server targets for the internal Guest area. */
    guestsTarget?: string | null;
    rsvpsTarget?: string | null;
    rsvpSettingsTarget?: string | null;
    /** Server target for the Wedding Information page. */
    informationTarget?: string | null;
    /** Server-authoritative planning cycle epoch for the current Wedding. */
    planningCycleVersion?: string | null;
    /** Server-authorized discovery target for the Event Management area. */
    eventsTarget?: string | null;
};

export function navigationQuery(
    context: NavigationContext | null | undefined,
): Record<string, string> {
    if (
        context?.state === 'ready' &&
        context.origin === 'wedding-dashboard' &&
        context.weddingId !== null
    ) {
        return {
            nav_origin: 'wedding-dashboard',
            nav_wedding: context.weddingId,
        };
    }
    return {
        nav_origin:
            context?.state === 'ready' && context.origin === 'invited-projects'
                ? 'invited-projects'
                : 'account',
    };
}
