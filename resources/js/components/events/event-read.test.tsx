import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import type { ReactNode } from 'react';
import EventIndexPage from '@/pages/events/index';
import EventShowPage from '@/pages/events/show';
import EventLifecycleActions from '@/components/events/event-lifecycle-actions';
import { fromWibInput, toWibInput } from '@/lib/event-datetime';
import {
    assertSafeNumericId,
    assertWeddingIdString,
    eventsIndexRoute,
    eventShowRoute,
    eventDeletedShowRoute,
} from '@/lib/event-routes';
import type {
    EventIndexProps,
    EventShowProps,
    EventWire,
} from '@/types/events';

vi.mock('@inertiajs/react', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@inertiajs/react')>();

    return {
        ...actual,
        Head: ({ children }: { children?: ReactNode }) => <>{children}</>,
        Link: ({
            href,
            children,
            ...rest
        }: {
            href: string;
            children?: ReactNode;
        }) => (
            <a href={href} {...rest}>
                {children}
            </a>
        ),
        router: {
            visit: vi.fn(),
            on: vi.fn(() => () => {}),
        },
        usePage: () => ({
            props: {
                navigationContext: {
                    state: 'ready',
                    origin: 'wedding-dashboard',
                    weddingId: '9007199254740993',
                    dashboardTarget: '/weddings/9007199254740993',
                    checklistTarget: '/weddings/9007199254740993/checklists',
                    returnTarget: '/weddings/9007199254740993',
                    fallbackTarget: null,
                    planningCycleVersion: '42',
                },
            },
        }),
    };
});

const eventWire: EventWire = {
    id: 7,
    title: 'Akad Nikah',
    description: null,
    start_at: '2026-12-01T08:30:45+07:00',
    end_at: '2026-12-01T10:00:00+07:00',
    location: 'Ballroom',
    status: 'Scheduled',
    persisted_status: 'Scheduled',
    cancellation_reason: null,
    deleted_at: null,
    version: 3,
    permissions: {
        view_deleted: true,
        create: true,
        update: true,
        schedule: false,
        cancel: true,
        reopen: false,
        delete: true,
        restore: false,
        manage_rundown: true,
    },
};

const indexProps: EventIndexProps = {
    weddingId: 9007199254740991,
    timezone: 'Asia/Jakarta',
    serverNow: '2026-11-18T10:00:00+07:00',
    events: {
        data: [
            {
                ...eventWire,
                id: 8,
                title: 'Resepsi',
                start_at: null,
                end_at: null,
                location: null,
                status: 'Draft',
                persisted_status: 'Draft',
                version: 0,
                warnings: [],
            },
            {
                ...eventWire,
                id: 9,
                title: 'Due Scheduled',
                start_at: '2026-01-01T10:00:00+07:00',
                end_at: '2026-01-01T12:00:00+07:00',
                status: 'Completed',
                persisted_status: 'Scheduled',
                version: 4,
                warnings: [
                    {
                        code: 'event_overlap',
                        message: 'Bertumpang tindih',
                        fields: ['start_at'],
                        related_ids: [7],
                    },
                ],
            },
        ],
        links: [
            { url: null, label: '&laquo; Previous', active: false },
            {
                url: '/weddings/9007199254740993/events?page=1',
                label: '1',
                active: true,
                page: 1,
            },
            { url: null, label: '&hellip;', active: false },
            {
                url: '/weddings/9007199254740993/events?page=2',
                label: '2',
                active: false,
                page: 2,
            },
            {
                url: '/weddings/9007199254740993/events?page=2',
                label: 'Next &raquo;',
                active: false,
            },
        ],
        meta: { current_page: 1, last_page: 2, per_page: 20, total: 21 },
    },
    filters: { deleted: 'active', status: null, per_page: 20 },
    permissions: { create: true, view_deleted: true },
};

const showProps: EventShowProps = {
    weddingId: 9007199254740991,
    timezone: 'Asia/Jakarta',
    serverNow: '2026-11-18T10:00:00+07:00',
    event: eventWire,
    rundown: {
        scheduled: [
            {
                id: 21,
                activity_name: 'Akad',
                description: null,
                start_at: '2026-12-01T08:30:45+07:00',
                end_at: '2026-12-01T09:00:45+07:00',
                permissions: { update: true, delete: true },
            },
        ],
        unscheduled: [
            {
                id: 22,
                activity_name: 'Persiapan',
                description: 'Tanpa jadwal',
                start_at: null,
                end_at: null,
                permissions: { update: true, delete: true },
            },
        ],
    },
    warnings: [
        {
            code: 'event_overlap',
            message: 'Bertumpang tindih dengan event lain',
            fields: ['start_at'],
            related_ids: [9],
        },
    ],
};

test('toWibInput renders Jakarta wall time with seconds from an offset instant', () => {
    expect(toWibInput('2026-11-18T03:30:45+07:00')).toBe('2026-11-18T03:30:45');
    expect(toWibInput('2026-11-17T20:30:45Z')).toBe('2026-11-18T03:30:45');
    expect(toWibInput('2026-12-31T18:00:00Z')).toBe('2027-01-01T01:00:00');
});

test('toWibInput passes null through and never invents the current time', () => {
    expect(toWibInput(null)).toBe('');
});

test('toWibInput rejects fractional seconds and garbage input', () => {
    expect(() => toWibInput('2026-11-18T03:30:45.123+07:00')).toThrow();
    expect(() => toWibInput('not-a-date')).toThrow();
});

test('fromWibInput accepts Jakarta local input and normalizes to seconds', () => {
    expect(fromWibInput('2026-11-18T10:00:30')).toEqual({
        ok: true,
        value: '2026-11-18T10:00:30',
    });
    expect(fromWibInput('2026-11-18T10:00')).toEqual({
        ok: true,
        value: '2026-11-18T10:00:00',
    });
});

test('fromWibInput maps an empty field to an explicit null for clearing', () => {
    expect(fromWibInput('')).toEqual({ ok: true, value: null });
    expect(fromWibInput('   ')).toEqual({ ok: true, value: null });
});

test('fromWibInput rejects impossible calendar values instead of rolling over', () => {
    for (const input of [
        '2026-02-30T10:00:00',
        '2026-13-01T00:00:00',
        '2026-11-18T25:00:00',
        '2026-11-18T10:60:00',
        '2026-11-18T10:00:60',
        'tomorrow 10:00',
    ]) {
        const result = fromWibInput(input);
        expect(result.ok).toBe(false);
    }
});

test('wedding id strings above the JS safe integer range stay exact in URLs', () => {
    expect(assertWeddingIdString('9007199254740993')).toBe('9007199254740993');
    expect(assertWeddingIdString('18446744073709551615')).toBe(
        '18446744073709551615',
    );
    expect(() => assertWeddingIdString('9007199254740993 ')).toThrow();
    expect(() => assertWeddingIdString('01')).toThrow();
    expect(() => assertWeddingIdString('18446744073709551616')).toThrow();
    expect(() => assertWeddingIdString('abc')).toThrow();
});

test('event and child ids must be safe JS integers', () => {
    expect(assertSafeNumericId(9007199254740991, 'event')).toBe(
        9007199254740991,
    );
    expect(() => assertSafeNumericId(9007199254740992, 'event')).toThrow();
    expect(() => assertSafeNumericId(1.5, 'event')).toThrow();
    expect(() => assertSafeNumericId(Number.NaN, 'event')).toThrow();
    expect(() =>
        assertSafeNumericId('7' as unknown as number, 'event'),
    ).toThrow();
});

test('index route keeps the exact wedding id string and query parameters', () => {
    const route = eventsIndexRoute('18446744073709551615', {
        page: '2',
        per_page: '5',
        status: 'Scheduled',
    });

    expect(route.url).toBe(
        '/weddings/18446744073709551615/events?page=2&per_page=5&status=Scheduled',
    );
    expect(route.method).toBe('get');
});

test('detail routes distinguish active and deleted access', () => {
    expect(eventShowRoute('18446744073709551615', 12).url).toBe(
        '/weddings/18446744073709551615/events/12',
    );
    expect(eventDeletedShowRoute('18446744073709551615', 12).url).toBe(
        '/weddings/18446744073709551615/events/12/deleted',
    );
});

test('canonical index page renders the heading and a scoped back link', () => {
    const html = renderToStaticMarkup(<EventIndexPage {...indexProps} />);

    expect(html).toContain('Event Management');
    expect(html).toContain('href="/weddings/9007199254740993"');
    expect(html).not.toContain('eventDummy');
});

test('canonical show page renders effective status and preserved seconds', () => {
    const html = renderToStaticMarkup(<EventShowPage {...showProps} />);

    expect(html).toContain('Akad Nikah');
    expect(html).toContain('Scheduled');
    expect(html).toContain('2026');
});

test('canonical index page renders server rows, effective status, and seconds', () => {
    const html = renderToStaticMarkup(<EventIndexPage {...indexProps} />);

    expect(html).toContain('Resepsi');
    expect(html).toContain('Due Scheduled');
    expect(html).toContain('Draft');
    expect(html).toContain('Completed');
    expect(html).toContain('10:00:00');
    expect(html).toContain('Belum dijadwalkan');
    expect(html).not.toContain('planned');
});

test('canonical index page renders pagination with passive ellipsis and preserved filters', () => {
    const html = renderToStaticMarkup(<EventIndexPage {...indexProps} />);

    expect(html).toContain('/weddings/9007199254740993/events?page=2');
    expect(html).toContain('…');
    expect(html).toContain('per_page');
});

test('detail uses its server-projected Event list scope for the back link', () => {
    const html = renderToStaticMarkup(
        <EventShowPage {...showProps} listReturn={{ status: 'Scheduled', page: 2, per_page: 10 }} />,
    );
    const href = html.match(/href="([^"]+)"/)?.[1];
    const url = new URL(href?.replaceAll('&amp;', '&') ?? '/', 'http://localhost');
    expect(url.pathname).toBe('/weddings/9007199254740993/events');
    expect(Object.fromEntries(url.searchParams)).toEqual({
        status: 'Scheduled',
        page: '2',
        per_page: '10',
    });
});

test('an uncertain lifecycle outcome shows an alert and disables a repeat deletion until review', () => {
    const html = renderToStaticMarkup(
        <EventLifecycleActions
            event={{ ...eventWire, permissions: { ...eventWire.permissions, delete: true } }}
            pending={false}
            errors={{}}
            execute={vi.fn()}
            review={vi.fn()}
            feedback={{
                phase: 'uncertain',
                errors: {},
                confirmation: null,
                message: 'Hasil permintaan belum diketahui.',
                feedback: null,
            }}
        />,
    );
    expect(html).toContain('role="alert">Hasil permintaan belum diketahui.');
    expect(html).toContain('Periksa data terbaru');
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>(?:(?!<\/button>).)*Delete Event/s);
});

test('canonical index page shows deleted filter only with view_deleted permission', () => {
    const withDeleted = renderToStaticMarkup(
        <EventIndexPage {...indexProps} />,
    );
    const withoutDeleted = renderToStaticMarkup(
        <EventIndexPage
            {...indexProps}
            permissions={{ create: false, view_deleted: false }}
        />,
    );

    expect(withDeleted).toContain('Deleted');
    expect(withoutDeleted).not.toContain('Deleted');
});

test('canonical index page renders the empty state when no events match', () => {
    const html = renderToStaticMarkup(
        <EventIndexPage
            {...indexProps}
            events={{
                data: [],
                links: [{ url: null, label: '1', active: true, page: 1 }],
                meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
            }}
        />,
    );

    expect(html).toContain('Belum ada event');
});

test('canonical show page renders grouped rundown with seconds preserved', () => {
    const html = renderToStaticMarkup(<EventShowPage {...showProps} />);

    expect(html).toContain('Akad');
    expect(html).toContain('Persiapan');
    expect(html).toContain('08:30:45');
    expect(html).toContain('09:00:45');
    expect(html).toContain('Dijadwalkan');
    expect(html).toContain('Belum dijadwalkan');
});

test('canonical show page surfaces informational warnings from the server', () => {
    const html = renderToStaticMarkup(<EventShowPage {...showProps} />);

    expect(html).toContain('event_overlap');
});

test('canonical show page renders the deleted variant as read-only with a deleted banner', () => {
    const html = renderToStaticMarkup(
        <EventShowPage
            {...showProps}
            event={{ ...eventWire, deleted_at: '2026-11-18T09:00:00+07:00' }}
        />,
    );

    expect(html).toContain('Akad Nikah');
    expect(html).toContain('dihapus');
});
