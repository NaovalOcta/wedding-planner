import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import ReminderAssessments from './reminder-assessments';
import { useAppointmentManagement } from '@/hooks/use-appointment-management';
import Management from '@/pages/project/appointment/appointment-manage';
import AppointmentTable from './table';
import AppointmentReminderPreview from './appointment-reminder-preview';
import { canonicalAppointmentStatuses } from '@/lib/appointment';
import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { update } from '@/actions/App/Http/Controllers/AppointmentController';
import type { AppointmentCard } from '@/types/project/appointment';

const state = vi.hoisted(() => ({ open: vi.fn(), get: vi.fn() }));
vi.mock('@/hooks/use-drawer-form', () => ({
    useDrawerForm: () => ({ open: state.open }),
}));
vi.mock('@inertiajs/react', () => ({
    router: { get: state.get, delete: vi.fn() },
    Head: () => null,
    usePage: () => ({ flash: {} }),
}));
vi.mock('./appointment-form', () => ({ default: () => null }));

const occurrence = {
    id: '9007199254740993',
    title: 'Catering',
    description: null,
    location: 'Hall',
    appointment_date: '2027-01-15',
    start_time: null,
    duration: null,
    kind: 'recurring' as const,
    recurrence_group_id: '9007199254740992',
    recurrence_sequence: 2,
    vendor: null,
    effective_status: 'upcoming' as const,
    reminder_preset: 'none' as const,
    reminder: { due_at: null, expired: false, eligible: false, warning: null },
    created_at: null,
    updated_at: null,
};
const card: AppointmentCard = {
    key: 'group:9007199254740992',
    kind: 'recurring',
    group_id: '9007199254740992',
    classification: 'active',
    surviving_count: 2,
    match: { representative_matches: false },
    representative: occurrence,
    permissions: { update: true, cancel: true, delete: true },
};
const actions = { onEdit: () => {}, onDelete: () => {}, onExpand: () => {} };

test('appointment write route retains exact identifiers, method and query', () => {
    const route = withStringRouteIds(update.patch)(
        { wedding: '9007199254740993', appointment: '9007199254740995' },
        { query: { status: 'upcoming' } },
    );

    expect(route).toEqual({
        method: 'patch',
        url: '/weddings/9007199254740993/appointments/9007199254740995?status=upcoming',
    });
});

test('appointment presentation uses only the four canonical lifecycle statuses', () => {
    expect(canonicalAppointmentStatuses).toEqual([
        'upcoming',
        'ongoing',
        'completed',
        'cancelled',
    ]);
});

test('table has ten columns no selection controls and a truthful child-match label', () => {
    const html = renderToStaticMarkup(
        <AppointmentTable cards={[card]} {...actions} />,
    );
    expect(html.match(/<th\s/g)).toHaveLength(10);
    expect(html.match(/<td\s/g)).toHaveLength(10);
    expect(html).not.toContain('type="checkbox"');
    expect(html).not.toContain('Select All');
    expect(html).toContain('Ada occurrence yang cocok');
    expect(html).toContain('aria-expanded="false"');
    expect(html).toContain('9007199254740993');
    expect(html).toContain('Hapus seluruh recurrence group');
});

test('empty and loading presentation span all ten columns', () => {
    expect(
        renderToStaticMarkup(<AppointmentTable cards={[]} {...actions} />),
    ).toContain('colSpan="10"');
    expect(
        renderToStaticMarkup(
            <AppointmentTable cards={[]} loading {...actions} />,
        ),
    ).toContain('Memuat');
});

test('off-page group focus retains an explicit whole-group delete action', () => {
    const html = renderToStaticMarkup(
        <AppointmentTable
            cards={[]}
            group={{
                id: '9007199254740992',
                kind: 'recurring',
                anchor_date: '2027-01-15',
                recurrence_interval: 1,
                recurrence_unit: 'month',
                requested_count: 3,
                surviving_count: 0,
                permissions: { delete: true },
                occurrences: [],
            }}
            {...actions}
        />,
    );
    expect(html).toContain('Hapus seluruh recurrence group');
    expect(html).toContain('<tbody aria-label="Recurrence group di luar hasil filter"');
    expect(html).toContain('Tidak ada Appointment yang cocok dengan filter.');
});

test('reminder preview initially shows at most three dated results in WIB', () => {
    const reminders = [1, 2, 3, 4].map((sequence) => ({
        sequence,
        appointment_date: `2027-01-0${sequence}`,
        due_at: `2027-01-0${sequence}T02:00:00Z`,
        expired: sequence === 1,
        eligible: sequence !== 1,
    }));
    const html = renderToStaticMarkup(
        <AppointmentReminderPreview reminders={reminders} />,
    );
    expect(html).toContain('09.00');
    expect(html).toContain('waktu pengingat sudah lewat');
    expect(html).toContain('2027-01-03');
    expect(html).not.toContain('2027-01-04');
    expect(html).toContain('aria-expanded="false"');

    const empty = renderToStaticMarkup(<AppointmentReminderPreview reminders={[]} />);
    expect(empty).toContain('Tidak ada jadwal pengingat.');
    expect(empty).not.toContain('<button');
});

test('primary Create action renders a native keyboard-accessible button', () => {
    const html = renderToStaticMarkup(
        <Management
            weddingId="1"
            appointments={{
                data: [],
                links: [],
                meta: {
                    current_page: 1,
                    last_page: 1,
                    per_page: 15,
                    total: 0,
                    from: null,
                    to: null,
                },
            }}
            filters={{
                classification: 'active',
                q: '',
                status: 'all',
                sort: 'default',
                direction: 'asc',
                page: 1,
                per_page: 15,
            }}
            permissions={{ create: true }}
            assessedAt="2026-11-09T19:00:00+07:00"
            statistics={{
                total: 0,
                upcoming: 0,
                ongoing: 0,
                completed: 0,
                cancelled: 0,
            }}
            nearestAppointments={[]}
        />,
    );
    expect(html).toMatch(/<button[^>]*aria-label="Tambah Appointment"/);
});

test('saved server reminder warnings retain adjacent exact occurrence identifiers', () => {
    const html = renderToStaticMarkup(
        <ReminderAssessments
            assessments={[
                {
                    occurrence_id: '9007199254740992',
                    due_at: '2027-01-01T09:00:00+07:00',
                    expired: true,
                    warning: 'reminder_expired',
                },
                {
                    occurrence_id: '9007199254740993',
                    due_at: '2027-01-02T09:00:00+07:00',
                    expired: true,
                    warning: 'reminder_expired',
                },
            ]}
        />,
    );
    expect(html).toContain('data-occurrence-id="9007199254740992"');
    expect(html).toContain('data-occurrence-id="9007199254740993"');
    expect(html).toContain('Penilaian pengingat dari server');
});

test('executing an old Edit callback after opening Create cannot replace the new drawer', () => {
    const store = new Map<string, string>();
    vi.stubGlobal('window', {
        sessionStorage: { getItem: (key: string) => store.get(key) ?? null },
        location: {
            origin: 'http://localhost',
            pathname: '/weddings/1/appointments/9007199254740993',
        },
    });
    let actions: ReturnType<typeof useAppointmentManagement>;
    const props = {
        weddingId: '1',
        filters: {
            classification: 'active',
            status: 'all',
            q: '',
            sort: 'default',
            direction: 'asc',
            page: 1,
            per_page: 15,
        },
    } as Parameters<typeof useAppointmentManagement>[0];
    function Harness() {
        actions = useAppointmentManagement(props);
        return null;
    }
    renderToStaticMarkup(<Harness />);
    state.open.mockClear();
    state.get.mockClear();
    actions!.edit('9007199254740993');
    const callback = state.get.mock.calls[0][2].onSuccess;
    const cancelRead = vi.fn();
    state.get.mock.calls[0][2].onCancelToken({ cancel: cancelRead });
    actions!.create();
    callback({
        props: {
            ...props,
            appointment: { ...occurrence, permissions: { update: true } },
        },
    });
    expect(state.open).toHaveBeenCalledTimes(1);
    expect(cancelRead).toHaveBeenCalledTimes(1);
    expect(state.open.mock.calls[0][0].title).toBe('Create New Appointment');
    vi.unstubAllGlobals();
});
