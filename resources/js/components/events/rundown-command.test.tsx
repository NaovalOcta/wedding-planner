import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import RundownForm, {
    validateRundownDraft,
} from '@/components/events/rundown-form';
import {
    buildReschedulePayload,
    mapRescheduleErrors,
    type RescheduleChildDraft,
} from '@/components/events/event-reschedule-form';
import { RundownTable } from '@/components/events/rundown-table';
import type { RundownWire } from '@/types/events';

vi.mock('@inertiajs/react', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@inertiajs/react')>();

    return {
        ...actual,
        Link: ({
            href,
            children,
        }: {
            href: string;
            children?: React.ReactNode;
        }) => <a href={href}>{children}</a>,
    };
});

const noop = () => {};

const scheduledItem: RundownWire = {
    id: 21,
    activity_name: 'Akad',
    description: null,
    start_at: '2026-12-01T08:30:45+07:00',
    end_at: '2026-12-01T09:00:45+07:00',
    permissions: { update: true, delete: true },
};

const unscheduledItem: RundownWire = {
    id: 22,
    activity_name: 'Persiapan',
    description: 'Tanpa jadwal',
    start_at: null,
    end_at: null,
    permissions: { update: true, delete: true },
};

test('rundown form create mode requires an activity name and allows empty schedule', () => {
    const html = renderToStaticMarkup(
        <RundownForm
            mode="create"
            pending={false}
            errors={{}}
            onSubmit={noop}
            onCancel={noop}
        />,
    );

    expect(html).toContain('activity_name');
    expect(html).toContain('Simpan Item');
    expect(
        validateRundownDraft({
            activity_name: '',
            description: '',
            start_at: '',
            end_at: '',
        }),
    ).toHaveProperty('activity_name');
    expect(
        validateRundownDraft({
            activity_name: 'Akad',
            description: '',
            start_at: '',
            end_at: '',
        }),
    ).toEqual({});
    expect(
        validateRundownDraft({
            activity_name: 'Akad',
            description: '',
            start_at: '2026-12-01T09:00:00',
            end_at: '2026-12-01T08:00:00',
        }),
    ).toHaveProperty('end_at');
});

test('rundown form update mode prefills values with seconds preserved', () => {
    const html = renderToStaticMarkup(
        <RundownForm
            mode="update"
            pending={false}
            errors={{}}
            initial={scheduledItem}
            onSubmit={noop}
            onCancel={noop}
        />,
    );

    expect(html).toContain('Akad');
    expect(html).toContain('2026-12-01T08:30:45');
    expect(html).toContain('2026-12-01T09:00:45');
    expect(html).toContain('Simpan Item');
});

const childA: RundownWire = {
    id: 31,
    activity_name: 'Akad',
    description: null,
    start_at: '2026-12-01T08:30:45+07:00',
    end_at: '2026-12-01T09:00:45+07:00',
    permissions: { update: true, delete: true },
};
const childB: RundownWire = {
    id: 32,
    activity_name: 'Persiapan',
    description: null,
    start_at: null,
    end_at: null,
    permissions: { update: true, delete: true },
};

test('buildReschedulePayload emits only dirty parent and child time changes', () => {
    const parent = {
        start_at: '2026-12-01T08:00:00',
        end_at: '2026-12-01T12:00:00',
    };
    const children: RescheduleChildDraft[] = [
        {
            id: 31,
            start_at: '2026-12-01T08:30:45',
            end_at: '2026-12-01T09:00:45',
        },
        { id: 32, start_at: '', end_at: '' },
    ];

    const unchanged = buildReschedulePayload(
        {
            start_at: '2026-12-01T08:00:00+07:00',
            end_at: '2026-12-01T12:00:00+07:00',
        },
        parent,
        [childA, childB],
        children,
    );
    expect(unchanged).toEqual({});

    const combined = buildReschedulePayload(
        {
            start_at: '2026-12-01T08:00:00+07:00',
            end_at: '2026-12-01T12:00:00+07:00',
        },
        { start_at: '2026-12-01T09:00:00', end_at: '2026-12-01T12:00:00' },
        [childA, childB],
        [
            {
                id: 31,
                start_at: '2026-12-01T08:30:45',
                end_at: '2026-12-01T09:30:00',
            },
            {
                id: 32,
                start_at: '2026-12-01T10:00:00',
                end_at: '2026-12-01T10:30:00',
            },
        ],
    );
    expect(combined).toEqual({
        start_at: '2026-12-01T09:00:00',
        end_at: '2026-12-01T12:00:00',
        rundown_items: [
            {
                id: 31,
                start_at: '2026-12-01T08:30:45',
                end_at: '2026-12-01T09:30:00',
            },
            {
                id: 32,
                start_at: '2026-12-01T10:00:00',
                end_at: '2026-12-01T10:30:00',
            },
        ],
    });
});

test('buildReschedulePayload supports clearing a child pair to nulls', () => {
    const payload = buildReschedulePayload(
        {
            start_at: '2026-12-01T08:00:00+07:00',
            end_at: '2026-12-01T12:00:00+07:00',
        },
        { start_at: '2026-12-01T08:00:00', end_at: '2026-12-01T12:00:00' },
        [childA],
        [{ id: 31, start_at: '', end_at: '' }],
    );

    expect(payload).toEqual({
        rundown_items: [{ id: 31, start_at: null, end_at: null }],
    });
});

test('buildReschedulePayload rejects invalid pairs instead of silently dropping them', () => {
    expect(() =>
        buildReschedulePayload(
            {
                start_at: '2026-12-01T08:00:00+07:00',
                end_at: '2026-12-01T12:00:00+07:00',
            },
            { start_at: '2026-12-01T08:00:00', end_at: '2026-12-01T12:00:00' },
            [childA],
            [{ id: 31, start_at: '2026-12-01T08:30:45', end_at: '' }],
        ),
    ).toThrow();
});

test('mapRescheduleErrors distinguishes submitted indices from retained child ids', () => {
    const submitted = [{ id: 31 }, { id: 32 }];
    const childIds = [31, 32, 99];

    const result = mapRescheduleErrors(
        {
            'rundown_items.0.start_at': 'Harus di dalam event.',
            'rundown_items.99.end_at': 'Retained tidak valid.',
        },
        submitted,
        childIds,
    );

    expect(result.childErrors[31]).toEqual({
        start_at: 'Harus di dalam event.',
    });
    expect(result.childErrors[99]).toEqual({ end_at: 'Retained tidak valid.' });
    expect(result.summary).toEqual([]);
});

test('mapRescheduleErrors reports collisions and unrecognized keys in the summary', () => {
    const submitted = [{ id: 31 }, { id: 32 }];
    // child id 1 collides with submitted index 1; only one child id exists below "submitted length"
    const childIds = [1, 2, 551];

    const result = mapRescheduleErrors(
        {
            'rundown_items.1.start_at': 'Ambiguous.',
            'rundown_items.777.end_at': 'Nowhere.',
            conflict: 'Stale version.',
        },
        submitted,
        childIds,
    );

    expect(result.childErrors[1]).toBeUndefined();
    expect(result.summary.join(' ')).toContain('rundown_items.1.start_at');
    expect(result.summary.join(' ')).toContain('rundown_items.777.end_at');
    expect(result.other.conflict).toBe('Stale version.');
});

test('rundown table renders row actions only when callbacks are provided', () => {
    const withActions = renderToStaticMarkup(
        <RundownTable
            rundown={{
                scheduled: [scheduledItem],
                unscheduled: [unscheduledItem],
            }}
            onEdit={noop}
            onDelete={noop}
        />,
    );
    const withoutActions = renderToStaticMarkup(
        <RundownTable
            rundown={{
                scheduled: [scheduledItem],
                unscheduled: [unscheduledItem],
            }}
        />,
    );

    expect(withActions).toContain('Edit item');
    expect(withActions).toContain('Delete item');
    expect(withoutActions).not.toContain('Edit item');
    expect(withoutActions).not.toContain('Delete item');
});

test('rundown table deleted variant never renders mutating actions', () => {
    const html = renderToStaticMarkup(
        <RundownTable
            rundown={{
                scheduled: [scheduledItem],
                unscheduled: [unscheduledItem],
            }}
            deleted
            onEdit={noop}
            onDelete={noop}
        />,
    );

    expect(html).not.toContain('Edit item');
    expect(html).not.toContain('Delete item');
});
