import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { resolveDashboardLinks } from './dashboard-navigation';
import DashboardOverview from './dashboard-overview';
import Dashboard from '@/pages/project/dashboard';
import type { NavigationContext } from '@/types/navigation';
import type { DashboardView } from './dashboard-view';

const page = vi.hoisted(() => ({ props: {} as { dashboard?: DashboardView; navigationContext: NavigationContext | null } }));
vi.mock('@inertiajs/react', () => ({ Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>, Head: () => null, usePage: () => ({ props: page.props }) }));

const id = '9007199254740993';
const base = `/weddings/${id}`;
const context: NavigationContext = { state: 'ready', origin: 'wedding-dashboard', weddingId: id, dashboardTarget: base, checklistTarget: `${base}/checklists`, eventsTarget: `${base}/events`, guestsTarget: `${base}/guests`, rsvpsTarget: `${base}/rsvps`, returnTarget: base, fallbackTarget: null };

test('navigation preserves exact Wedding identity and rejects foreign or missing capabilities', () => {
    expect(resolveDashboardLinks(context)).toEqual({ checklist: `${base}/checklists`, budget: `${base}/budgets`, events: `${base}/events`, guests: `${base}/guests`, rsvps: `${base}/rsvps` });
    expect(resolveDashboardLinks({ ...context, eventsTarget: null, guestsTarget: '/weddings/2/guests', rsvpsTarget: '//evil.test' })).toMatchObject({ events: null, guests: null, rsvps: null });
    expect(resolveDashboardLinks({ ...context, dashboardTarget: '/weddings/2' }).budget).toBeNull();
    expect(resolveDashboardLinks({ ...context, origin: 'invited-projects' }).checklist).toBeNull();
    expect(resolveDashboardLinks({ ...context, weddingId: '01' }).budget).toBeNull();
    expect(resolveDashboardLinks({ ...context, state: 'invalid' }).budget).toBeNull();
    expect(resolveDashboardLinks({ ...context, origin: 'account' }).budget).toBeNull();
    expect(resolveDashboardLinks({ ...context, checklistTarget: `${base}/checklists\n`, rsvpsTarget: null }).checklist).toBeNull();
    expect(resolveDashboardLinks({ ...context, guestsTarget: null }).rsvps).toBe(`${base}/rsvps`);
});

test('unavailable cards keep their headings without fabricated values', () => {
    const unavailable = { state: 'unavailable' } as const;
    const html = renderToStaticMarkup(<DashboardOverview view={{ wedding: unavailable, planning: unavailable, budget: unavailable, activities: unavailable, guests: unavailable }} links={resolveDashboardLinks(null)} />);
    for (const heading of ['Dashboard Overview', 'Lihat ringkasan project pernikahan Anda', 'Wedding Summary', 'Planning Progress', 'Budget Summary', 'Upcoming Activities', 'Guest & RSVP Summary']) expect(html).toContain(heading.replace('&', '&amp;'));
    expect(html).not.toContain('Wedding Celebration');
});

test('renders supplied summaries without deriving business values or fabricating times', () => {
    const view: DashboardView = {
        wedding: { state: 'ready', data: { name: 'Contoh', statusLabel: 'Planning', description: null, dateLabel: null, venueLabel: null, estimateLabel: null, countdownLabel: '10 hari' } },
        planning: { state: 'ready', data: { eligibleTasks: 0, completedTasks: 0, progressPercent: 0 } },
        budget: { state: 'ready', data: { estimate: '9007199254740993', actualExpense: '10', remainingBudget: '-12', knownPaid: '0', unknownPaymentExpenses: 1, totalPaid: null, remainingPayment: null, paymentPercent: null, paymentDataComplete: false, overBudget: true, categories: ['A', 'B', 'C', 'D'].map(key => ({ key, name: key, estimate: '1' })) } },
        activities: { state: 'ready', sources: ['event', 'appointment'], data: [{ key: '1', kind: 'event', timing: 'ongoing', title: 'Acara', dateLabel: 'Senin', timeLabel: null, location: null }, { key: '1', kind: 'appointment', timing: 'upcoming', title: 'Janji', dateLabel: 'Selasa', timeLabel: null, location: null }, { key: '2', kind: 'event', timing: 'upcoming', title: 'Ketiga', dateLabel: 'Rabu', timeLabel: null, location: null }, { key: '2', kind: 'appointment', timing: 'upcoming', title: 'Keempat', dateLabel: 'Kamis', timeLabel: null, location: null }] },
        guests: { state: 'ready', data: { totalGroups: 0, attendingGroups: 0, decliningGroups: 0, pendingGroups: 0, attendingPeople: 0, confirmationPercent: 0, requiresReview: true } },
    };
    const html = renderToStaticMarkup(<DashboardOverview view={view} links={resolveDashboardLinks(context)} />);
    for (const value of ['10 hari', '0 dari 0 tugas', 'Rp 9.007.199.254.740.993', '-Rp 12', 'Estimasi Anggaran Terbesar', 'Data pembayaran belum lengkap', 'Memerlukan peninjauan', '0 orang']) expect(html).toContain(value);
    expect(html).toContain('Data pembayaran belum lengkap \u00b7 Dibayar diketahui: Rp 0 \u00b7 1 pengeluaran belum diketahui');
    expect(html.indexOf('Acara</strong>')).toBeLessThan(html.indexOf('Janji</strong>'));
    expect(html).not.toContain('00:00');
    expect(html.indexOf('>A</span>')).toBeLessThan(html.indexOf('>D</span>'));
});

test('authoritative empty states remain distinct from unavailable', () => {
    const empty = { state: 'empty' } as const;
    const html = renderToStaticMarkup(<DashboardOverview view={{ wedding: empty, planning: empty, budget: empty, activities: { state: 'empty', sources: ['event', 'appointment'] }, guests: empty }} links={resolveDashboardLinks(null)} />);
    expect(html).toContain('Belum ada grup tamu aktif.');
    expect(html).toContain('Belum ada anggaran.');
    expect(html).toContain('Belum ada tugas yang memenuhi syarat \u00b7 0%');
    expect(html).not.toContain('Data ringkasan belum tersedia.');
});

test('denied sources do not show their action links and activity scope is explicit', () => {
    const unavailable = { state: 'unavailable' } as const;
    const view: DashboardView = { wedding: unavailable, planning: unavailable, budget: unavailable,
        activities: { state: 'empty', sources: ['appointment'] }, guests: unavailable };
    const html = renderToStaticMarkup(<DashboardOverview view={view} links={resolveDashboardLinks(context)} />);
    expect(html).toContain('Tidak ada janji temu yang memenuhi syarat.');
    for (const link of [`${base}/checklists`, `${base}/budgets`, `${base}/events`, `${base}/guests`, `${base}/rsvps`]) expect(html).not.toContain(`href="${link}"`);
});

test('review indicator appears only when the guest summary requires it', () => {
    const unavailable = { state: 'unavailable' } as const;
    const guest = { totalGroups: 1, attendingGroups: 0, decliningGroups: 0, pendingGroups: 1, attendingPeople: 0, confirmationPercent: 0, requiresReview: false };
    const view: DashboardView = { wedding: unavailable, planning: unavailable, budget: unavailable, activities: unavailable, guests: { state: 'ready', data: guest } };
    expect(renderToStaticMarkup(<DashboardOverview view={view} links={resolveDashboardLinks(null)} />)).not.toContain('Memerlukan peninjauan');
    expect(renderToStaticMarkup(<DashboardOverview view={{ ...view, guests: { state: 'ready', data: { ...guest, requiresReview: true } } }} links={resolveDashboardLinks(null)} />)).toContain('Memerlukan peninjauan');
});

test('canonical page consumes the dashboard prop and contextual links', () => {
    const unavailable = { state: 'unavailable' } as const;
    page.props = { navigationContext: context, dashboard: { wedding: { state: 'ready', data: { name: 'Pernikahan Contoh', statusLabel: 'Planning', description: null, dateLabel: null, venueLabel: null, estimateLabel: null, countdownLabel: null } }, planning: { state: 'empty' }, budget: unavailable, activities: unavailable, guests: unavailable } };
    const html = renderToStaticMarkup(<Dashboard />);
    expect(html).toContain('Pernikahan Contoh');
    expect(html).toContain(`href="${base}/checklists"`);
    expect(html).not.toContain(`href="${base}/budgets"`);
    page.props = { navigationContext: context };
    expect(renderToStaticMarkup(<Dashboard />)).not.toContain('Pernikahan Contoh');
});
