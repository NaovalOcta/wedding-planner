import type { ComponentProps, ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { beforeEach, expect, test, vi } from 'vite-plus/test';
import { ListCheck, User } from 'lucide-react';
import { NavMain } from '@/components/nav-main';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import AppSidebarLayout from '@/layouts/app/app-sidebar-layout';
import type { NavigationContext } from '@/types/navigation';

const state = vi.hoisted(() => ({
    url: '/weddings/9007199254740993/checklists/7?view=all',
    props: {
        sidebarOpen: true,
        auth: { user: null },
        navigationContext: null as NavigationContext | null,
    },
}));

vi.mock('@inertiajs/react', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@inertiajs/react')>();
    return {
        ...actual,
        usePage: () => ({ url: state.url, props: state.props }),
        Link: ({ href, children, prefetch: _prefetch, ...props }: {
            href: string | { url: string };
            children: ReactNode;
            prefetch?: boolean;
        } & Omit<ComponentProps<'a'>, 'href'>) => (
            <a href={typeof href === 'string' ? href : href.url} {...props}>
                {children}
            </a>
        ),
    };
});

const weddingId = '9007199254740993';
const dashboard = `/weddings/${weddingId}`;

beforeEach(() => {
    state.url = `${dashboard}/checklists/7?view=all`;
    state.props = {
        sidebarOpen: true,
        auth: { user: null },
        navigationContext: {
            state: 'ready',
            origin: 'wedding-dashboard',
            weddingId,
            dashboardTarget: dashboard,
            checklistTarget: `${dashboard}/checklists`,
            guestsTarget: `${dashboard}/guests`,
            rsvpsTarget: `${dashboard}/rsvps`,
            rsvpSettingsTarget: `${dashboard}/rsvp-settings`,
            eventsTarget: `${dashboard}/events`,
            returnTarget: dashboard,
            fallbackTarget: null,
        },
    };
});

function renderLayout(): string {
    return renderToStaticMarkup(
        <TooltipProvider>
            <AppSidebarLayout>Page content</AppSidebarLayout>
        </TooltipProvider>,
    );
}

function anchorFor(html: string, text: string): string | undefined {
    return html.match(/<a\b[^>]*>[\s\S]*?<\/a>/g)?.find((anchor) =>
        anchor.includes(`>${text}</span>`),
    );
}

test('the Wedding layout renders its expanded brand and authorized dashboard link', () => {
    const html = renderLayout();
    const brand = html.match(/<a\b[^>]*aria-label="Dashboard Wedding"[^>]*>[\s\S]*?<\/a>/)?.[0];

    expect(brand).toContain(`href="${dashboard}"`);
    expect(brand).toContain('size-10');
    expect(brand).toContain('Eternia');
    expect(brand).toContain('Wedding Planner');
    expect(html).toContain('aria-expanded="true"');
});

test('the collapsed Wedding header removes the brand and keeps the expand control', () => {
    state.props.sidebarOpen = false;
    const html = renderLayout();

    expect(html).not.toContain('aria-label="Dashboard Wedding"');
    expect(html).toContain('aria-label="Toggle sidebar"');
    expect(html).toContain('aria-expanded="false"');
});

test('the collapsed Wedding menu exposes each authorized child as its own icon link', () => {
    state.props.sidebarOpen = false;
    const html = renderLayout();
    const labels = ['Checklist', 'Budget', 'Vendor', 'Appointment', 'Event', 'Guest', 'RSVP', 'RSVP Setting'];

    for (const label of labels) {
        const link = anchorFor(html, label);
        expect(link, label).toContain('data-sidebar="menu-button"');
        expect(link, label).toContain('<svg');
        expect(link, label).toContain(`/weddings/${weddingId}/`);
    }
    expect(labels.map((label) => html.indexOf(`>${label}</span>`))).toEqual(
        labels.map((label) => html.indexOf(`>${label}</span>`)).sort((a, b) => a - b),
    );
    expect(anchorFor(html, 'Checklist')).toContain('aria-current="page"');
    expect(anchorFor(html, 'Checklist')).toContain('lucide-list-check');
    expect(anchorFor(html, 'Budget')).toContain('lucide-dollar-sign');
    expect(anchorFor(html, 'Event')).toContain(`href="${dashboard}/events"`);
});

test('expanded navigation keeps its active group and scoped destination', () => {
    const html = renderLayout();
    const link = anchorFor(html, 'Checklist');

    expect(link).toContain('data-sidebar="menu-sub-button"');
    expect(link).toContain('aria-current="page"');
    expect(html).toMatch(/aria-expanded="true"[^>]*>[\s\S]*?>Planning<\/span>/);
});

test('collapsed groups keep duplicate labels separate and omit missing targets', () => {
    const html = renderToStaticMarkup(
        <TooltipProvider>
            <SidebarProvider defaultOpen={false}>
                <NavMain flattenGroups items={[
                    { title: 'First', items: [
                        { title: 'Shared', href: '/weddings/12/first', icon: ListCheck },
                        { title: 'Omitted', icon: User },
                    ] },
                    { title: 'Second', items: [
                        { title: 'Shared', href: '/weddings/12/second', icon: User },
                        { title: 'Unavailable', disabled: true, icon: User },
                    ] },
                ]} />
            </SidebarProvider>
        </TooltipProvider>,
    );

    expect(html).toContain('href="/weddings/12/first"');
    expect(html).toContain('href="/weddings/12/second"');
    expect(html.match(/>Shared<\/span>/g)).toHaveLength(2);
    expect(html).not.toContain('>Omitted</span>');
    expect(html).toMatch(/<button[^>]*disabled[^>]*>[\s\S]*?>Unavailable<\/span><\/button>/);
});

test('the collapsed Wedding menu does not turn unavailable destinations into links', () => {
    state.props.sidebarOpen = false;
    if (state.props.navigationContext) {
        state.props.navigationContext.eventsTarget = null;
        state.props.navigationContext.guestsTarget = null;
    }
    const html = renderLayout();

    expect(anchorFor(html, 'Event')).toBeUndefined();
    expect(anchorFor(html, 'Guest')).toBeUndefined();
    expect(html).toMatch(/<button[^>]*disabled[^>]*>[\s\S]*?>Event<\/span><\/button>/);
});

test('the Account layout remains separate when no Wedding context is present', () => {
    state.props.navigationContext = null;
    const html = renderLayout();

    expect(html).toContain('href="/admin/dashboard"');
    expect(html).toContain('Eternia');
    expect(html).not.toContain(`/weddings/${weddingId}`);
});
