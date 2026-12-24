import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import {
    buildEventVisit,
    classifyOutcome,
    operationForCommand,
    type EventCommand,
    type EventConfirmation,
    type EventScope,
    type EventFeedback,
} from '@/lib/event-commands';

const scope: EventScope = {
    wedding: '9007199254740993',
    cycle: '42',
    version: 3,
};

const versionScope: EventScope = { wedding: '9007199254740993', cycle: '42' };

const FINGERPRINT = 'a'.repeat(64);

test('create draft sends intent, cycle and fields but no version', () => {
    const visit = buildEventVisit(
        { kind: 'create', intent: 'draft' },
        versionScope,
        {
            title: 'Akad',
            start_at: null,
        },
    );

    expect(visit.method).toBe('post');
    expect(visit.url).toBe('/weddings/9007199254740993/events');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        intent: 'draft',
        title: 'Akad',
        start_at: null,
    });
    expect(visit.data).not.toHaveProperty('expected_version');
});

test('create scheduled sends the schedule intent', () => {
    const visit = buildEventVisit(
        { kind: 'create', intent: 'schedule' },
        versionScope,
        {
            title: 'Resepsi',
            location: 'Ballroom',
            start_at: '2026-12-01T10:00:00',
            end_at: '2026-12-01T12:00:00',
        },
    );

    expect(visit.data.intent).toBe('schedule');
    expect(visit.data).not.toHaveProperty('expected_version');
});

test('create drops nothing whitelisted and keeps explicit nulls', () => {
    const visit = buildEventVisit(
        { kind: 'create', intent: 'draft' },
        versionScope,
        {
            title: 'Draft Only',
            description: null,
            location: null,
        },
    );

    expect(visit.data).toEqual({
        expected_cycle: '42',
        intent: 'draft',
        title: 'Draft Only',
        description: null,
        location: null,
    });
});

test('update uses PATCH with cycle and captured version, omitting untouched fields', () => {
    const visit = buildEventVisit({ kind: 'update', event: 7 }, scope, {
        title: 'Baru',
    });

    expect(visit.method).toBe('patch');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        title: 'Baru',
    });
});

test('update distinguishes omitted keys from explicit null clears', () => {
    const visit = buildEventVisit({ kind: 'update', event: 7 }, scope, {
        location: null,
        description: null,
    });

    expect(visit.data).toHaveProperty('location', null);
    expect(visit.data).toHaveProperty('description', null);
    expect(visit.data).not.toHaveProperty('title');
    expect(visit.data).not.toHaveProperty('start_at');
});

test('schedule posts to the dedicated endpoint with cycle and version', () => {
    const visit = buildEventVisit({ kind: 'schedule', event: 7 }, scope, {
        location: 'Aula',
        start_at: '2026-12-01T10:00:00',
        end_at: '2026-12-01T12:00:00',
    });

    expect(visit.method).toBe('post');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7/schedule');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        location: 'Aula',
        start_at: '2026-12-01T10:00:00',
        end_at: '2026-12-01T12:00:00',
    });
    expect(visit.data).not.toHaveProperty('intent');
});

test('reschedule sends only time fields and a sanitized child list', () => {
    const visit = buildEventVisit({ kind: 'reschedule', event: 7 }, scope, {
        start_at: '2026-12-01T09:00:00',
        rundown_items: [
            {
                id: 11,
                start_at: '2026-12-01T09:00:00',
                end_at: '2026-12-01T09:30:00',
            },
        ],
        title: 'Tidak diizinkan',
        activity_name: 'Juga tidak',
    });

    expect(visit.method).toBe('post');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7/reschedule');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        start_at: '2026-12-01T09:00:00',
        rundown_items: [
            {
                id: 11,
                start_at: '2026-12-01T09:00:00',
                end_at: '2026-12-01T09:30:00',
            },
        ],
    });
    expect(() =>
        buildEventVisit({ kind: 'reschedule', event: 7 }, scope, {
            rundown_items: [
                { id: 11, start_at: null, end_at: null, hacker: 'x' },
            ],
        }),
    ).toThrow();
});

test('reschedule rejects unsafe or non-integer child identifiers', () => {
    expect(() =>
        buildEventVisit({ kind: 'reschedule', event: 7 }, scope, {
            rundown_items: [{ id: Number.NaN, start_at: null, end_at: null }],
        }),
    ).toThrow();
    expect(() =>
        buildEventVisit({ kind: 'reschedule', event: 7 }, scope, {
            rundown_items: [{ id: 1.5, start_at: null, end_at: null }],
        }),
    ).toThrow();
});

test('cancel carries the optional reason and preserves child events implicitly', () => {
    const visit = buildEventVisit({ kind: 'cancel', event: 7 }, scope, {
        cancellation_reason: 'Hujan',
    });

    expect(visit.method).toBe('post');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7/cancel');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        cancellation_reason: 'Hujan',
    });
});

test('reopen sends cycle and version only', () => {
    const visit = buildEventVisit({ kind: 'reopen', event: 7 }, scope, {});

    expect(visit.data).toEqual({ expected_cycle: '42', expected_version: 3 });
});

test('delete requires explicit confirmed true and sends version', () => {
    const visit = buildEventVisit({ kind: 'delete', event: 7 }, scope, {
        confirmed: true,
    });

    expect(visit.method).toBe('delete');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7');
    expect(visit.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        confirmed: true,
    });
    expect(() =>
        buildEventVisit({ kind: 'delete', event: 7 }, scope, {
            confirmed: false,
        }),
    ).toThrow();
    expect(() =>
        buildEventVisit({ kind: 'delete', event: 7 }, scope, {}),
    ).toThrow();
});

test('restore uses the scoped deletedEvent parameter', () => {
    const visit = buildEventVisit(
        { kind: 'restore', deletedEvent: 7 },
        scope,
        {},
    );

    expect(visit.method).toBe('post');
    expect(visit.url).toBe('/weddings/9007199254740993/events/7/restore');
    expect(visit.data).toEqual({ expected_cycle: '42', expected_version: 3 });
});

test('rundown commands share the aggregate version and scoped routes', () => {
    const created = buildEventVisit(
        { kind: 'rundown_create', event: 7 },
        scope,
        {
            activity_name: 'Akad',
        },
    );
    expect(created.method).toBe('post');
    expect(created.url).toBe(
        '/weddings/9007199254740993/events/7/rundown-items',
    );
    expect(created.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        activity_name: 'Akad',
    });

    const updated = buildEventVisit(
        { kind: 'rundown_update', event: 7, rundownItem: 11 },
        scope,
        {
            activity_name: 'Akad',
            start_at: null,
        },
    );
    expect(updated.method).toBe('patch');
    expect(updated.url).toBe(
        '/weddings/9007199254740993/events/7/rundown-items/11',
    );
    expect(updated.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        activity_name: 'Akad',
        start_at: null,
    });

    const deleted = buildEventVisit(
        { kind: 'rundown_delete', event: 7, rundownItem: 11 },
        scope,
        { confirmed: true },
    );
    expect(deleted.method).toBe('delete');
    expect(deleted.data).toEqual({
        expected_cycle: '42',
        expected_version: 3,
        confirmed: true,
    });
});

test('forbidden keys in fields abort the build instead of leaking', () => {
    for (const key of [
        'expected_cycle',
        'expected_version',
        'acknowledged_warning_fingerprint',
        'wedding_id',
        'weddingId',
        'event_id',
        'eventId',
        'status',
        'persisted_status',
        'deleted_at',
        'lock_version',
        'role',
        'permissions',
        'intent',
    ]) {
        expect(() =>
            buildEventVisit({ kind: 'update', event: 7 }, scope, {
                [key]: 'x',
            }),
        ).toThrow();
    }
});

test('cancel and update reject the destroy-only confirmed marker', () => {
    expect(() =>
        buildEventVisit({ kind: 'cancel', event: 7 }, scope, {
            confirmed: true,
        }),
    ).toThrow();
    expect(() =>
        buildEventVisit({ kind: 'update', event: 7 }, scope, {
            confirmed: true,
        }),
    ).toThrow();
});

test('fingerprint option is attached only for explicit consent with a 64 hex value', () => {
    const visit = buildEventVisit(
        { kind: 'update', event: 7 },
        scope,
        { title: 'Baru' },
        {
            acknowledgedWarningFingerprint: FINGERPRINT,
        },
    );

    expect(visit.data.acknowledged_warning_fingerprint).toBe(FINGERPRINT);
    expect(() =>
        buildEventVisit(
            { kind: 'update', event: 7 },
            scope,
            {},
            { acknowledgedWarningFingerprint: 'not-hex' },
        ),
    ).toThrow();
});

test('malformed cycle scope aborts the build', () => {
    expect(() =>
        buildEventVisit(
            { kind: 'update', event: 7 },
            { wedding: '9007199254740993', cycle: '042', version: 3 },
            {},
        ),
    ).toThrow();
    expect(() =>
        buildEventVisit(
            { kind: 'update', event: 7 },
            {
                wedding: '9007199254740993',
                cycle: '18446744073709551616',
                version: 3,
            },
            {},
        ),
    ).toThrow();
    expect(() =>
        buildEventVisit(
            { kind: 'update', event: 7 },
            { wedding: '9007199254740993', cycle: '', version: 3 },
            {},
        ),
    ).toThrow();
});

test('wedding scope strings above the JS safe range stay exact', () => {
    const big = '18446744073709551615';
    const visit = buildEventVisit(
        { kind: 'reopen', event: 7 },
        { wedding: big, cycle: '42', version: 0 },
        {},
    );

    expect(visit.url).toBe('/weddings/18446744073709551615/events/7/reopen');
});

test('event ids must be safe integers', () => {
    expect(() =>
        buildEventVisit({ kind: 'update', event: 9007199254740992 }, scope, {}),
    ).toThrow();
    expect(() =>
        buildEventVisit(
            { kind: 'rundown_update', event: 7, rundownItem: 9007199254740992 },
            scope,
            {},
        ),
    ).toThrow();
    expect(() =>
        buildEventVisit({ kind: 'restore', deletedEvent: 1.5 }, scope, {}),
    ).toThrow();
});

function page({
    cycle = '42',
    weddingId = '9007199254740993',
    errors = {},
    feedback = null,
    confirmation = null,
}: {
    cycle?: string | null;
    weddingId?: string | null;
    errors?: Record<string, string>;
    feedback?: EventFeedback | null;
    confirmation?: EventConfirmation | null;
}) {
    return {
        url: '/weddings/9007199254740993/events/7',
        flash: {
            event_feedback: feedback,
            event_confirmation: confirmation,
        },
        props: {
            errors,
            navigationContext: { weddingId, planningCycleVersion: cycle },
        },
    };
}

const attemptBase = {
    command: { kind: 'update', event: 7 } as EventCommand,
    wedding: '9007199254740993',
    cycle: '42',
};

import EventForm, { validateEventDraft } from '@/components/events/event-form';

const noop = () => {};

test('create form offers both intents and requires a title, with no status select', () => {
    const html = renderToStaticMarkup(
        <EventForm
            mode="create"
            pending={false}
            errors={{}}
            onSubmit={noop}
            onCancel={noop}
        />,
    );

    expect(html).toContain('Simpan sebagai Draft');
    expect(html).toContain('Jadwalkan Event');
    expect(html).toContain('title');
    expect(html).not.toContain('name="status"');
    expect(html).toContain('step="1"');
});

test('update form is prefilled and submits a single save action', () => {
    const html = renderToStaticMarkup(
        <EventForm
            mode="update"
            pending={false}
            errors={{}}
            initial={{
                title: 'Akad Nikah',
                description: 'Terang',
                location: 'Aula',
                start_at: '2026-12-01T08:30:45+07:00',
                end_at: '2026-12-01T10:00:00+07:00',
            }}
            onSubmit={noop}
            onCancel={noop}
        />,
    );

    expect(html).toContain('Akad Nikah');
    expect(html).toContain('2026-12-01T08:30:45');
    expect(html).toContain('2026-12-01T10:00:00');
    expect(html).toContain('Simpan Perubahan');
    expect(html).not.toContain('Simpan sebagai Draft');
});

test('schedule editor exposes the dedicated scheduling action', () => {
    const html = renderToStaticMarkup(
        <EventForm
            mode="schedule"
            pending={false}
            errors={{}}
            onSubmit={noop}
            onCancel={noop}
        />,
    );

    expect(html).toContain('Jadwalkan Event');
    expect(html).toContain('location');
});

test('validateEventDraft requires title and a complete pair', () => {
    expect(
        validateEventDraft(
            {
                title: '',
                description: '',
                location: '',
                start_at: '',
                end_at: '',
            },
            'create-draft',
        ),
    ).toHaveProperty('title');
    expect(
        validateEventDraft(
            {
                title: 'A',
                description: '',
                location: '',
                start_at: '2026-12-01T10:00:00',
                end_at: '',
            },
            'create-draft',
        ),
    ).toHaveProperty('end_at');
    expect(
        validateEventDraft(
            {
                title: 'A',
                description: '',
                location: '',
                start_at: '2026-12-01T10:00:00',
                end_at: '2026-12-01T09:00:00',
            },
            'create-draft',
        ),
    ).toHaveProperty('end_at');
});

test('validateEventDraft schedule intent requires location, pair and a future end', () => {
    expect(
        validateEventDraft(
            {
                title: 'A',
                description: '',
                location: '',
                start_at: '',
                end_at: '',
            },
            'schedule',
            '2026-11-18T10:00:00+07:00',
        ),
    ).toMatchObject({
        location: expect.any(String),
        start_at: expect.any(String),
    });
    expect(
        validateEventDraft(
            {
                title: 'A',
                description: '',
                location: 'Aula',
                start_at: '2026-12-01T10:00:00',
                end_at: '2026-12-01T12:00:00',
            },
            'schedule',
            '2026-11-18T10:00:00+07:00',
        ),
    ).toEqual({});
    expect(
        validateEventDraft(
            {
                title: 'A',
                description: '',
                location: 'Aula',
                start_at: '2026-11-01T10:00:00',
                end_at: '2026-11-01T12:00:00',
            },
            'schedule',
            '2026-11-18T10:00:00+07:00',
        ),
    ).toHaveProperty('end_at');
});

test('validateEventDraft rejects impossible calendar values without rolling over', () => {
    const errors = validateEventDraft(
        {
            title: 'A',
            description: '',
            location: '',
            start_at: '2026-02-30T10:00:00',
            end_at: '2026-02-30T12:00:00',
        },
        'create-draft',
    );

    expect(errors.start_at).toEqual(expect.any(String));
});

import EventLifecycleActions from '@/components/events/event-lifecycle-actions';

const lifecycleBase = {
    id: 7,
    title: 'Akad Nikah',
    description: null,
    start_at: '2026-12-01T08:30:45+07:00',
    end_at: '2026-12-01T10:00:00+07:00',
    location: 'Aula',
    status: 'Scheduled' as const,
    persisted_status: 'Scheduled' as const,
    cancellation_reason: null,
    deleted_at: null,
    version: 3,
};

const lifecyclePermissions = {
    view_deleted: true,
    create: true,
    update: true,
    schedule: false,
    cancel: true,
    reopen: false,
    delete: true,
    restore: false,
    manage_rundown: true,
};

test('lifecycle actions render cancel and delete for an eligible Scheduled event', () => {
    const html = renderToStaticMarkup(
        <EventLifecycleActions
            event={{ ...lifecycleBase, permissions: lifecyclePermissions }}

            pending={false}
            errors={{}}
            execute={noop}
        />,
    );

    expect(html).toContain('Cancel Event');
    expect(html).toContain('Delete Event');
    expect(html).not.toContain('Reopen Event');
    expect(html).not.toContain('Restore Event');
});

test('lifecycle actions render reopen for a Cancelled event only', () => {
    const html = renderToStaticMarkup(
        <EventLifecycleActions
            event={{
                ...lifecycleBase,
                status: 'Cancelled',
                persisted_status: 'Cancelled',
                permissions: {
                    ...lifecyclePermissions,
                    cancel: false,
                    reopen: true,
                    delete: true,
                },
            }}

            pending={false}
            errors={{}}
            execute={noop}
        />,
    );

    expect(html).toContain('Reopen Event');
    expect(html).not.toContain('Cancel Event');
});

test('lifecycle actions render restore only on the deleted variant', () => {
    const html = renderToStaticMarkup(
        <EventLifecycleActions
            event={{
                ...lifecycleBase,
                deleted_at: '2026-11-18T09:00:00+07:00',
                permissions: {
                    ...lifecyclePermissions,
                    cancel: false,
                    delete: false,
                    restore: true,
                },
            }}

            pending={false}
            errors={{}}
            execute={noop}
        />,
    );

    expect(html).toContain('Restore Event');
    expect(html).not.toContain('Delete Event');
    expect(html).not.toContain('Cancel Event');
});

test('classifyOutcome detects saved feedback matching the attempt', () => {
    const result = classifyOutcome(
        page({
            feedback: { operation: 'update', result: 'saved', version: 4 },
        }),
        attemptBase,
    );

    expect(result).toEqual({
        kind: 'saved',
        feedback: { operation: 'update', result: 'saved', version: 4 },
    });
});

test('classifyOutcome rejects feedback for a different operation or wedding', () => {
    expect(
        classifyOutcome(
            page({ feedback: { operation: 'delete', result: 'hard_deleted' } }),
            attemptBase,
        ).kind,
    ).toBe('uncertain');
    expect(
        classifyOutcome(
            page({
                weddingId: '18446744073709551615',
                feedback: { operation: 'update', result: 'saved', version: 4 },
            }),
            attemptBase,
        ).kind,
    ).toBe('uncertain');
});

test('classifyOutcome surfaces the warning challenge instead of saving', () => {
    const result = classifyOutcome(
        page({
            confirmation: {
                required: true,
                warnings: [
                    {
                        code: 'event_overlap',
                        message: 'Bertumpang tindih',
                        fields: ['start_at'],
                        related_ids: [9],
                    },
                ],
                fingerprint: FINGERPRINT,
            },
        }),
        attemptBase,
    );

    expect(result.kind).toBe('warning');
});

test('classifyOutcome maps validation errors back to the invalid state', () => {
    const result = classifyOutcome(
        page({ errors: { title: 'The title field is required.' } }),
        attemptBase,
    );

    expect(result).toEqual({
        kind: 'invalid',
        errors: { title: 'The title field is required.' },
    });
});

test('classifyOutcome distinguishes conflict and cycle failures', () => {
    expect(
        classifyOutcome(
            page({
                errors: {
                    conflict:
                        'The Event changed. Reload it before trying again.',
                },
            }),
            attemptBase,
        ),
    ).toEqual({
        kind: 'conflict',
        message: 'The Event changed. Reload it before trying again.',
    });
    expect(
        classifyOutcome(
            page({
                errors: { expected_cycle: 'The planning cycle has changed.' },
            }),
            attemptBase,
        ).kind,
    ).toBe('cycle');
    expect(
        classifyOutcome(page({ cycle: '43', errors: {} }), attemptBase).kind,
    ).toBe('cycle');
});

test('classifyOutcome reports uncertainty when nothing identifiable comes back', () => {
    expect(classifyOutcome(page({}), attemptBase).kind).toBe('uncertain');
    expect(classifyOutcome(null, attemptBase).kind).toBe('uncertain');
});

test('operationForCommand covers every command without leaking aliases', () => {
    const kinds: EventCommand['kind'][] = [
        'create',
        'update',
        'schedule',
        'reschedule',
        'cancel',
        'reopen',
        'delete',
        'restore',
        'rundown_create',
        'rundown_update',
        'rundown_delete',
    ];
    for (const kind of kinds) {
        const operation = operationForCommand(kind);
        expect(typeof operation).toBe('string');
        expect(operation.length).toBeGreaterThan(0);
    }
    expect(operationForCommand('create')).toBe('create');
    expect(operationForCommand('delete')).toBe('delete');
    expect(operationForCommand('rundown_delete')).toBe('rundown_delete');
});
