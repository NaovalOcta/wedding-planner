import { renderToStaticMarkup } from 'react-dom/server';
import type { ReactNode } from 'react';
import { expect, test, vi } from 'vite-plus/test';
import GuestDetail from '@/pages/guests/show';
import Guests from '@/pages/project/guest/guest-manage';
import { guestRoute } from '@/lib/guest-route';
const state = vi.hoisted(() => ({
    error: 'Only an expired pending grant may be reissued.',
    forms: [] as Record<string, unknown>[],
}));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({
        children,
        href,
    }: {
        children: ReactNode;
        href: string | { url: string };
    }) => <a href={typeof href === 'string' ? href : href.url}>{children}</a>,
    router: { post: vi.fn(), get: vi.fn(), patch: vi.fn(), cancelAll: vi.fn() },
    usePage: () => ({ props: {} }),
    useForm: (data: Record<string, unknown>) => (
        state.forms.push(data),
        {
            data,
            errors: Object.keys(data).every((key) => key === 'expected_cycle')
                ? { reconfirmation: state.error }
                : {},
            processing: false,
            setData: vi.fn(),
            post: vi.fn(),
            patch: vi.fn(),
        }
    ),
}));
test.each(['pending', 'removed'])(
    'Guest moderation renders server rejection for %s operation',
    (status) => {
        const html = renderToStaticMarkup(
            <GuestDetail
                weddingId="1"
                planningCycleVersion={'1'}
                guestRouteTemplates={{
                    index: '/index',
                    rsvpSettings: '/rsvp-settings',
                    show: '/__GUEST__',
                    name: '/__GUEST__',
                    override: '/__GUEST__',
                    preview: '/__GUEST__',
                    remove: '/__GUEST__',
                    restore: '/__GUEST__',
                    reissue: '/__GUEST__',
                }}
                guests={{
                    data: [
                        {
                            id: '2',
                            capabilities: {
                                correctName: true,
                                overrideRsvp: true,
                                previewRemoval: true,
                                remove: true,
                                restore: true,
                                reissue: true,
                            },
                            relationship: null,
                            created_at: null,
                            name: 'Guest',
                            phone: '+62****7890',
                            state: status,
                            rsvp: null,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                statistics={{}}
                permissions={{
                    manage: true,
                    capabilities: {
                        view: true,
                        updateSettings: true,
                        copyLink: false,
                        regenerateLink: false,
                        bulkRemove: false,
                        export: false,
                    },
                }}
                settings={{
                    max_pax_per_rsvp: 2,
                    capacity: 0,
                    rsvp_deadline_days_before: 15,
                }}
                removalReasons={{}}
            />,
        );
        expect(html).toContain(state.error);
    },
);

test('guest links preserve large decimal ids using server route templates', () => {
    const html = renderToStaticMarkup(
        <Guests
            weddingId="1"
            planningCycleVersion={'1'}
            guestRouteTemplates={{
                index: '/index',
                rsvpSettings: '/rsvp-settings',
                show: '/scoped-guests/__GUEST__',
                name: '',
                override: '',
                preview: '',
                remove: '',
                restore: '',
                reissue: '',
            }}
            guests={{
                data: [
                    {
                        id: '9007199254740993',
                        capabilities: {
                            correctName: false,
                            overrideRsvp: false,
                            previewRemoval: false,
                            remove: false,
                            restore: false,
                            reissue: false,
                        },
                        name: 'Guest',
                        relationship: null,
                        created_at: null,
                        phone: null,
                        state: 'without_rsvp',
                        rsvp: null,
                    },
                ],
                current_page: 1,
                last_page: 1,
                total: 1,
                per_page: 25,
            }}
            removalReasons={{}} bulkRemoveTemplate="/bulk-remove" exportUrls={{ csv: '/exports/csv', pdf: '/exports/pdf' }}
            statistics={{}}
            permissions={{
                manage: false,
                capabilities: {
                    view: true,
                    updateSettings: false,
                    copyLink: false,
                    regenerateLink: false,
                    bulkRemove: false,
                    export: false,
                },
            }}
            settings={{
                max_pax_per_rsvp: 2,
                capacity: 0,
                rsvp_deadline_days_before: 15,
            }}
        />,
    );
    expect(html).toContain('/scoped-guests/9007199254740993');
});
test('guest route adapter preserves exact ids for mutations and rejects malformed input', () => {
    expect(
        guestRoute('/weddings/1/guests/__GUEST__/rsvp', '9007199254740993'),
    ).toBe('/weddings/1/guests/9007199254740993/rsvp');
    for (const id of ['0', '01', '-1', '1.0', '9223372036854775808']) {
        expect(() =>
            guestRoute('/weddings/1/guests/__GUEST__/rsvp', id),
        ).toThrow();
    }
    expect(() => guestRoute('/no-placeholder', '1')).toThrow();
});
test('guest management forms retain the rendered planning cycle', () => {
    state.forms.length = 0;
    const templates = {
        index: '/index',
        rsvpSettings: '/rsvp-settings',
        show: '/__GUEST__',
        name: '/__GUEST__',
        override: '/__GUEST__',
        preview: '/__GUEST__',
        remove: '/__GUEST__',
        restore: '/__GUEST__',
        reissue: '/__GUEST__',
    };
    const props = {
        weddingId: '1',
        planningCycleVersion: '9007199254740993',
        guestRouteTemplates: templates,
        guests: {
            data: [
                {
                    id: '1',
                    name: 'Guest',
                    relationship: null,
                    created_at: null,
                    phone: null,
                    state: 'active',
                    rsvp: null,
                    capabilities: {
                        correctName: true,
                        overrideRsvp: true,
                        previewRemoval: true,
                        remove: true,
                        restore: false,
                        reissue: false,
                    },
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
            per_page: 25,
        },
        removalReasons: {},
        bulkRemoveTemplate: '/bulk-remove',
        exportUrls: { csv: '/exports/csv', pdf: '/exports/pdf' },
        statistics: {},
        permissions: {
            manage: true,
            capabilities: {
                view: true,
                updateSettings: true,
                copyLink: false,
                regenerateLink: false,
                bulkRemove: false,
                export: false,
            },
        },
        settings: {
            max_pax_per_rsvp: 2,
            capacity: 0,
            rsvp_deadline_days_before: 15,
        },
    };
    renderToStaticMarkup(<Guests {...props} />);
    renderToStaticMarkup(<GuestDetail {...props} removalReasons={{}} />);
    expect(state.forms.length).toBeGreaterThan(0);
    expect(
        state.forms.every((data) => data.expected_cycle === '9007199254740993'),
    ).toBe(true);
});
test('guest detail does not offer actions when server capabilities deny them', () => {
    const denied = {
        correctName: false,
        overrideRsvp: false,
        previewRemoval: false,
        remove: false,
        restore: false,
        reissue: false,
    };
    const html = renderToStaticMarkup(
        <GuestDetail
            weddingId="1"
            planningCycleVersion="1"
            guestRouteTemplates={{
                index: '/index',
                rsvpSettings: '/rsvp-settings',
                show: '/__GUEST__',
                name: '/__GUEST__',
                override: '/__GUEST__',
                preview: '/__GUEST__',
                remove: '/__GUEST__',
                restore: '/__GUEST__',
                reissue: '/__GUEST__',
            }}
            guests={{
                data: [
                    {
                        id: '1',
                        name: 'Guest',
                        relationship: null,
                        created_at: null,
                        phone: null,
                        state: 'active',
                        rsvp: null,
                        capabilities: denied,
                    },
                ],
                current_page: 1,
                last_page: 1,
                total: 1,
            }}
            statistics={{}}
            permissions={{
                manage: true,
                capabilities: {
                    view: true,
                    updateSettings: false,
                    copyLink: false,
                    regenerateLink: false,
                    bulkRemove: false,
                    export: false,
                },
            }}
            settings={{
                max_pax_per_rsvp: 2,
                capacity: 0,
                rsvp_deadline_days_before: 15,
            }}
            removalReasons={{}}
        />,
    );
    expect(html).not.toContain('Simpan nama');
    expect(html).not.toContain('Lihat pesan');
});

test('guest navigation uses server wedding routes without numeric conversion', () => {
    const html = renderToStaticMarkup(
        <GuestDetail
            weddingId="9007199254740993"
            planningCycleVersion="1"
            guestRouteTemplates={{
                index: '/server-index',
                rsvpSettings: '/server-rsvp-settings',
                show: '/__GUEST__',
                name: '/__GUEST__',
                override: '/__GUEST__',
                preview: '/__GUEST__',
                remove: '/__GUEST__',
                restore: '/__GUEST__',
                reissue: '/__GUEST__',
            }}
            guests={{
                data: [
                    {
                        id: '1',
                        name: 'Guest',
                        relationship: null,
                        created_at: null,
                        phone: null,
                        state: 'without_rsvp',
                        rsvp: null,
                        capabilities: {
                            correctName: false,
                            overrideRsvp: false,
                            previewRemoval: false,
                            remove: false,
                            restore: false,
                            reissue: false,
                        },
                    },
                ],
                current_page: 1,
                last_page: 1,
                total: 1,
            }}
            statistics={{}}
            permissions={{
                manage: false,
                capabilities: {
                    view: true,
                    updateSettings: false,
                    copyLink: false,
                    regenerateLink: false,
                    bulkRemove: false,
                    export: false,
                },
            }}
            settings={{
                max_pax_per_rsvp: 2,
                capacity: 0,
                rsvp_deadline_days_before: 15,
            }}
            removalReasons={{}}
        />,
    );
    expect(html).toContain('href="/server-index"');
});

test('pending guest still shows grant expiry when reissue is not yet available', () => {
    const html = renderToStaticMarkup(
        <GuestDetail
            weddingId="1"
            planningCycleVersion="1"
            guestRouteTemplates={{
                index: '/index',
                rsvpSettings: '/rsvp-settings',
                show: '/__GUEST__',
                name: '/__GUEST__',
                override: '/__GUEST__',
                preview: '/__GUEST__',
                remove: '/__GUEST__',
                restore: '/__GUEST__',
                reissue: '/__GUEST__',
            }}
            guests={{
                data: [
                    {
                        id: '1',
                        name: 'Guest',
                        relationship: null,
                        created_at: null,
                        phone: null,
                        state: 'pending',
                        rsvp: null,
                        reconfirmation_expires_at: '2030-01-01',
                        capabilities: {
                            correctName: false,
                            overrideRsvp: false,
                            previewRemoval: true,
                            remove: true,
                            restore: false,
                            reissue: false,
                        },
                    },
                ],
                current_page: 1,
                last_page: 1,
                total: 1,
            }}
            statistics={{}}
            permissions={{
                manage: true,
                capabilities: {
                    view: true,
                    updateSettings: true,
                    copyLink: false,
                    regenerateLink: false,
                    bulkRemove: false,
                    export: false,
                },
            }}
            settings={{
                max_pax_per_rsvp: 2,
                capacity: 0,
                rsvp_deadline_days_before: 15,
            }}
            removalReasons={{}}
        />,
    );
    expect(html).toContain('2030-01-01');
    expect(html).not.toContain('Terbitkan ulang grant');
});

test('guest pagination omits empty filters rather than serializing null', () => {
    const html = renderToStaticMarkup(
        <Guests
            weddingId="1"
            planningCycleVersion="1"
            guestRouteTemplates={{
                index: '/index',
                rsvpSettings: '/rsvp-settings',
                show: '/__GUEST__',
                name: '/__GUEST__',
                override: '/__GUEST__',
                preview: '/__GUEST__',
                remove: '/__GUEST__',
                restore: '/__GUEST__',
                reissue: '/__GUEST__',
            }}
            guests={{ data: [], current_page: 1, last_page: 2, total: 2, per_page: 25 }}
            removalReasons={{}} bulkRemoveTemplate="/bulk-remove" exportUrls={{ csv: '/exports/csv', pdf: '/exports/pdf' }}
            filters={{ search: null }}
            statistics={{}}
            permissions={{
                manage: false,
                capabilities: {
                    view: true,
                    updateSettings: false,
                    copyLink: false,
                    regenerateLink: false,
                    bulkRemove: false,
                    export: false,
                },
            }}
            settings={{
                max_pax_per_rsvp: 2,
                capacity: 0,
                rsvp_deadline_days_before: 15,
            }}
        />,
    );
    expect(html).toContain('Berikutnya');
    expect(html).toContain('Halaman 1 dari 2');
    expect(html).not.toContain('type="submit"');
});
