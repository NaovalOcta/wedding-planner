import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

registerHooks({
    resolve(specifier, context, nextResolve) {
        return nextResolve(
            specifier === './budget' ? './budget.ts' : specifier,
            context,
        );
    },
});

const {
    appointmentDraft,
    appointmentPayload,
    appointmentQuery,
    appointmentSort,
    appointmentPreview,
    appointmentErrorFocusSelector,
    appointmentReturnFocusSelector,
} = await import('../../resources/js/lib/appointment.ts');

const {
    beginAppointmentMutation,
    finishAppointmentMutation,
    appointmentMutation,
    reviewAppointmentMutation,
} = await import('../../resources/js/lib/appointment.ts');

test('validation focus follows form order and falls back to the matching alert', () => {
    assert.equal(
        appointmentErrorFocusSelector({ location: 'x', title: 'x' }),
        '[role="dialog"] #title',
    );
    assert.equal(
        appointmentErrorFocusSelector({ wedding_vendor_id: 'x' }),
        '[role="dialog"] #wedding_vendor_id',
    );
    assert.equal(
        appointmentErrorFocusSelector({ appointment: 'x' }),
        '[role="dialog"] [data-appointment-error="appointment"]',
    );
    assert.equal(
        appointmentErrorFocusSelector({
            reminder_preset: 'x',
            recurrence_unit: 'x',
        }),
        '[role="dialog"] [data-appointment-error="recurrence_unit"]',
    );
    assert.equal(appointmentErrorFocusSelector({}), null);
});

test('return focus selector preserves an exact wedding-scoped target', () => {
    assert.equal(
        appointmentReturnFocusSelector('9007199254740993'),
        '[data-appointment-return-focus="9007199254740993"]',
    );
    assert.throws(() => appointmentReturnFocusSelector('not-an-id'));
});

test('unknown mutation locks survive new openings and stale callbacks cannot clear a newer intent', () => {
    const values = new Map<string, string>();
    const storage = {
        getItem: (key: string) => values.get(key) ?? null,
        setItem: (key: string, value: string) => {
            values.set(key, value);
        },
        removeItem: (key: string) => {
            values.delete(key);
        },
    };
    const first = beginAppointmentMutation(
        storage,
        '1',
        'create',
        null,
        'first',
    );
    assert.equal(first, 'first');
    finishAppointmentMutation(storage, '1', first, 'unknown');
    assert.equal(
        beginAppointmentMutation(storage, '1', 'create', null, 'retry'),
        null,
    );
    assert.equal(appointmentMutation(storage, '2'), null);
    assert.equal(reviewAppointmentMutation(storage, '1', false), false);
    assert.equal(reviewAppointmentMutation(storage, '1', true), true);
    assert.equal(
        beginAppointmentMutation(storage, '1', 'create', null, 'second'),
        'second',
    );
    finishAppointmentMutation(storage, '1', 'first', 'confirmed');
    assert.equal(appointmentMutation(storage, '1')?.token, 'second');
    finishAppointmentMutation(storage, '1', 'second', 'rejected');
    assert.equal(appointmentMutation(storage, '1'), null);
});

test('new drafts are independent and preserve empty civil values', () => {
    const first = appointmentDraft(null);
    first.title = 'changed';
    assert.equal(appointmentDraft(null).title, '');
    assert.equal(first.appointment_date, '');
    assert.equal(first.includeTime, false);
    assert.throws(() => appointmentPayload(first, null), /appointment_date/);
});

const saved = {
    title: 'Catering',
    description: null,
    location: 'Malang',
    appointment_date: '2027-01-31',
    start_time: '23:30:41',
    duration: null,
    reminder_preset: 'none',
    vendor: { id: '9007199254740993', vendor_name: 'Vendor' },
};

test('unchanged edits are empty and unrelated edits preserve seconds and vendor', () => {
    const original = appointmentDraft(saved);
    assert.equal(original.includeTime, true);
    assert.deepEqual(appointmentPayload({ ...original }, original), {});
    assert.deepEqual(
        appointmentPayload({ ...original, title: 'New title' }, original),
        { title: 'New title' },
    );
    assert.deepEqual(
        appointmentPayload({ ...original, start_time: '09:15' }, original),
        { start_time: '09:15:00' },
    );
    assert.deepEqual(
        appointmentPayload({ ...original, wedding_vendor_id: null }, original),
        { wedding_vendor_id: null },
    );
});

test('time-off clears duration and nullable fields explicitly', () => {
    const original = appointmentDraft({
        ...saved,
        duration: 60,
        description: 'old',
    });
    assert.deepEqual(
        appointmentPayload(
            { ...original, includeTime: false, description: '' },
            original,
        ),
        {
            description: null,
            start_time: null,
            duration: null,
        },
    );
});

test('create sends a flat allowlisted payload with exact identifiers', () => {
    const draft = {
        ...appointmentDraft(null),
        title: ' Meeting ',
        location: ' Hall ',
        appointment_date: '2028-02-29',
        wedding_vendor_id: '9007199254740993',
    };
    const body = appointmentPayload(
        { ...draft, status: 'cancelled', id: '2' },
        null,
    );
    assert.deepEqual(body, {
        title: 'Meeting',
        description: null,
        location: 'Hall',
        appointment_date: '2028-02-29',
        start_time: null,
        duration: null,
        reminder_preset: 'none',
        wedding_vendor_id: '9007199254740993',
        recurrence_enabled: false,
    });
    assert.throws(() =>
        appointmentPayload(
            { ...draft, wedding_vendor_id: 9007199254740992 },
            null,
        ),
    );
    assert.throws(() =>
        appointmentPayload(
            { ...draft, wedding_vendor_id: '9223372036854775808' },
            null,
        ),
    );
});

test('invalid civil dates required fields times durations and reminder modes are rejected', () => {
    const draft = {
        ...appointmentDraft(null),
        title: 'Meeting',
        location: 'Hall',
        appointment_date: '2027-02-28',
    };
    for (const change of [
        { appointment_date: '2027-02-29' },
        { appointment_date: '' },
        { location: ' ' },
        { includeTime: true, start_time: '24:00' },
        { includeTime: true, start_time: '09:00', duration: '0' },
        { includeTime: true, start_time: '09:00', duration: '1441' },
        { reminder_preset: 'minutes_5_before' },
        {
            includeTime: true,
            start_time: '09:00',
            reminder_preset: 'on_day_0900',
        },
    ])
        assert.throws(() => appointmentPayload({ ...draft, ...change }, null));
    for (const duration of ['', '1', '1440']) {
        assert.equal(
            appointmentPayload(
                { ...draft, includeTime: true, start_time: '09:00', duration },
                null,
            ).duration,
            duration === '' ? null : Number(duration),
        );
    }
});

test('recurrence is constrained on create and never included in edits', () => {
    const draft = {
        ...appointmentDraft(saved),
        recurrence_enabled: true,
        recurrence_count: 3,
        recurrence_interval: 1,
        recurrence_unit: 'month',
    };
    assert.equal(appointmentPayload(draft, null).recurrence_count, 3);
    assert.deepEqual(appointmentPayload(draft, appointmentDraft(saved)), {});
    for (const change of [
        { recurrence_count: 31 },
        { recurrence_count: 1 },
        { recurrence_interval: 0 },
        { recurrence_unit: 'year' },
    ]) {
        assert.throws(() => appointmentPayload({ ...draft, ...change }, null));
    }
});

test('specific statuses omit classification and queries whitelist exact values', () => {
    assert.deepEqual(
        appointmentQuery({
            classification: 'history',
            status: 'cancelled',
            q: ' Hall ',
            page: 2,
            per_page: 30,
            sort: 'created_at',
            direction: 'desc',
            return_to: 'https://example.com',
        }),
        {
            q: 'Hall',
            status: 'cancelled',
            sort: 'created_at',
            direction: 'desc',
            page: 2,
            per_page: 30,
        },
    );
    assert.equal(
        appointmentQuery({ status: 'all', classification: null })
            .classification,
        'active',
    );
    assert.equal(
        appointmentQuery({ status: 'all', classification: 'history' })
            .classification,
        'history',
    );
});

test('all nine sort choices map creation dates separately from scheduled starts', () => {
    assert.deepEqual(
        [
            'all',
            'title_asc',
            'title_desc',
            'date_newewst',
            'date_oldest',
            'start_date_asc',
            'start_date_desc',
            'duration_asc',
            'duration_desc',
        ].map(appointmentSort),
        [
            ['default', 'asc'],
            ['title', 'asc'],
            ['title', 'desc'],
            ['created_at', 'desc'],
            ['created_at', 'asc'],
            ['appointment_date', 'asc'],
            ['appointment_date', 'desc'],
            ['duration', 'asc'],
            ['duration', 'desc'],
        ],
    );
});

test('monthly preview uses the original anchor rather than chaining clamped months', () => {
    const draft = {
        ...appointmentDraft(saved),
        recurrence_enabled: true,
        recurrence_count: 3,
        recurrence_interval: 1,
        recurrence_unit: 'month',
        reminder_preset: 'at_start',
    };
    const preview = appointmentPreview(draft, new Date('2027-01-31T16:30:41Z'));
    assert.deepEqual(
        preview.map((item) => item.appointment_date),
        ['2027-01-31', '2027-02-28', '2027-03-31'],
    );
    assert.equal(preview[0].expired, false);
    assert.equal(preview[0].eligible, true);
    assert.equal(
        appointmentPreview(draft, new Date('2027-01-31T16:30:41.001Z'))[0]
            .expired,
        true,
    );
});

test('calendar reminders use Jakarta nine oclock and expired previews never prevent payloads', () => {
    const draft = {
        ...appointmentDraft(null),
        title: 'Meeting',
        location: 'Hall',
        appointment_date: '2028-03-01',
        reminder_preset: 'day_before_0900',
    };
    assert.equal(
        appointmentPreview(draft, new Date('2028-03-01T00:00:00Z'))[0].due_at,
        '2028-02-29T09:00:00+07:00',
    );
    assert.equal(
        appointmentPreview(draft, new Date('2028-03-01T00:00:00Z'))[0].expired,
        true,
    );
    assert.equal(
        appointmentPayload(draft, null).reminder_preset,
        'day_before_0900',
    );
    assert.deepEqual(
        appointmentPreview({ ...draft, appointment_date: '' }, new Date()),
        [],
    );
});

test('preview depends on schedule fields even before title and location are filled', () => {
    const draft = {
        ...appointmentDraft(null),
        appointment_date: '2027-01-15',
        reminder_preset: 'on_day_0900',
    };
    assert.equal(
        appointmentPreview(draft, new Date('2027-01-15T00:00:00Z'))[0]?.due_at,
        '2027-01-15T09:00:00+07:00',
    );
});

test('cancelled occurrence preview is ineligible even when its reminder is future', () => {
    const draft = appointmentDraft({
        ...saved,
        reminder_preset: 'at_start',
        effective_status: 'cancelled',
    });
    assert.equal(
        appointmentPreview(draft, new Date('2027-01-01T00:00:00Z'))[0].eligible,
        false,
    );
});

test('query limit counts unicode characters without splitting an emoji', () => {
    assert.equal(appointmentQuery({ q: '😀'.repeat(256) }).q, '😀'.repeat(255));
});

test('every canonical timed reminder uses the correct elapsed or civil offset', () => {
    const draft = {
        ...appointmentDraft(saved),
        appointment_date: '2028-03-01',
        start_time: '00:04:31',
    };
    const expected = {
        none: null,
        at_start: '2028-03-01T00:04:31+07:00',
        minutes_5_before: '2028-02-29T23:59:31+07:00',
        minutes_10_before: '2028-02-29T23:54:31+07:00',
        minutes_15_before: '2028-02-29T23:49:31+07:00',
        minutes_30_before: '2028-02-29T23:34:31+07:00',
        hour_1_before: '2028-02-29T23:04:31+07:00',
        hours_2_before: '2028-02-29T22:04:31+07:00',
        day_before_0900: '2028-02-29T09:00:00+07:00',
        two_days_before_0900: '2028-02-28T09:00:00+07:00',
        week_before_0900: '2028-02-23T09:00:00+07:00',
    };
    for (const [reminder_preset, due_at] of Object.entries(expected)) {
        assert.equal(
            appointmentPreview(
                { ...draft, reminder_preset },
                new Date('2028-01-01T00:00:00Z'),
            )[0].due_at,
            due_at,
        );
    }
});

test('date range and recurring previews do not wrap out of the supported civil range', () => {
    for (const appointment_date of ['1000-01-01', '9999-12-31']) {
        const draft = {
            ...appointmentDraft(saved),
            appointment_date,
            reminder_preset: 'none',
        };
        assert.equal(
            appointmentPayload(draft, null).appointment_date,
            appointment_date,
        );
        assert.equal(
            appointmentPreview(draft, new Date('2026-01-01T00:00:00Z'))[0]
                .appointment_date,
            appointment_date,
        );
    }
    const overflow = {
        ...appointmentDraft(saved),
        appointment_date: '9999-12-31',
        recurrence_enabled: true,
        recurrence_count: 2,
        recurrence_unit: 'day',
    };
    assert.deepEqual(appointmentPreview(overflow, new Date()), []);
});
