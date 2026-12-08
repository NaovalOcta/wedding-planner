import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import RsvpManage from '@/pages/project/rsvp/rsvp-manage';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { get: vi.fn(), cancelAll: vi.fn() },
}));

const baseProps = (overrideCapability: boolean) => ({
    weddingId: '9007199254740993',
    planningCycleVersion: '7',
    indexUrl: '/weddings/9007199254740993/rsvps',
    guestRouteTemplates: {
        override: '/weddings/9007199254740993/guests/__GUEST__/rsvp',
    },
    rsvps: {
        data: [
            {
                rsvp_id: '9007199254740995',
                guest_id: '9007199254740993',
                guest_name: 'Tamu Uji',
                relationship: 'family',
                phone: '+62****7890',
                attendance_status: 'hadir',
                pax_confirmed: 2,
                responded_at: '2026-10-20T10:00:00+00:00',
                confirmed_at: '2026-10-20T10:00:00+00:00',
                capabilities: { overrideRsvp: overrideCapability },
            },
            {
                rsvp_id: '9007199254740997',
                guest_id: '9007199254740996',
                guest_name: 'Tambahan Uji',
                relationship: null,
                phone: null,
                attendance_status: 'pending',
                pax_confirmed: null,
                responded_at: null,
                confirmed_at: null,
                capabilities: { overrideRsvp: false },
            },
        ],
        total: 2,
        current_page: 1,
        per_page: 25,
        last_page: 1,
    },
    filters: {},
});

test('rsvp listing renders guest identity, attendance labels and masked phone exactly as received', () => {
    const html = renderToStaticMarkup(<RsvpManage {...baseProps(false)} />);
    expect(html).toContain('RSVP Management');
    expect(html).toContain('Tamu Uji');
    expect(html).toContain('Tambahan Uji');
    expect(html).toContain('Hadir');
    expect(html).toContain('Menunggu Konfirmasi');
    expect(html).toContain('+62****7890');
    expect(html).toContain('2');
    expect(html).toContain('Halaman 1 dari 1');
    expect(html).toContain('Menampilkan 1–2 dari 2 respons RSVP');
    expect(html).not.toContain('type="submit"');
});

test('override control renders only for rows the server marked override-eligible', () => {
    const eligible = renderToStaticMarkup(<RsvpManage {...baseProps(true)} />);
    expect(eligible).toContain('Override RSVP Tamu Uji');
    expect(eligible).not.toContain('Override RSVP Tambahan Uji');
    const denied = renderToStaticMarkup(<RsvpManage {...baseProps(false)} />);
    expect(denied).not.toContain('Override RSVP');
});

test('rsvp listing shows an empty state instead of fabricated rows', () => {
    const props = baseProps(true);
    props.rsvps = { data: [], total: 0, current_page: 1, per_page: 25, last_page: 1 };
    const html = renderToStaticMarkup(<RsvpManage {...props} />);
    expect(html).toContain('Tidak ada data RSVP.');
    expect(html).toContain('Menampilkan 0 dari 0 respons RSVP');
});
