import { resourceId } from './budget';

type MutationStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;
type MutationMarker = { token: string; kind: string; id: string | null };
const mutationKey = (wedding: string) =>
    `appointment:uncertain:${resourceId(wedding)}`;

export function appointmentMutation(
    storage: MutationStorage,
    wedding: string,
): MutationMarker | null {
    const value = storage.getItem(mutationKey(wedding));
    if (value === null) return null;
    try {
        return JSON.parse(value) as MutationMarker;
    } catch {
        return { token: 'invalid', kind: 'unknown', id: null };
    }
}

export function beginAppointmentMutation(
    storage: MutationStorage,
    wedding: string,
    kind: string,
    id: string | null,
    token: string,
): string | null {
    if (appointmentMutation(storage, wedding) !== null) return null;
    storage.setItem(
        mutationKey(wedding),
        JSON.stringify({
            token,
            kind,
            id: id === null ? null : resourceId(id),
        }),
    );
    return token;
}

export function finishAppointmentMutation(
    storage: MutationStorage,
    wedding: string,
    token: string | null,
    outcome: 'confirmed' | 'rejected' | 'unknown',
): void {
    if (
        outcome !== 'unknown' &&
        token !== null &&
        appointmentMutation(storage, wedding)?.token === token
    )
        storage.removeItem(mutationKey(wedding));
}

export function reviewAppointmentMutation(
    storage: MutationStorage,
    wedding: string,
    authorizedReadReviewed: boolean,
): boolean {
    if (!authorizedReadReviewed) return false;
    storage.removeItem(mutationKey(wedding));
    return true;
}

export const canonicalAppointmentStatuses = [
    'upcoming',
    'ongoing',
    'completed',
    'cancelled',
] as const;
export const canonicalAppointmentReminders = [
    'none',
    'on_day_0900',
    'at_start',
    'minutes_5_before',
    'minutes_10_before',
    'minutes_15_before',
    'minutes_30_before',
    'hour_1_before',
    'hours_2_before',
    'day_before_0900',
    'two_days_before_0900',
    'week_before_0900',
] as const;
export type AppointmentStatus = (typeof canonicalAppointmentStatuses)[number];
export type AppointmentReminder =
    (typeof canonicalAppointmentReminders)[number];
export type AppointmentRecurrenceUnit = 'day' | 'week' | 'month';
export type AppointmentDraft = {
    title: string;
    description: string;
    location: string;
    appointment_date: string;
    includeTime: boolean;
    start_time: string;
    duration: string;
    cancelled: boolean;
    reminder_preset: AppointmentReminder;
    wedding_vendor_id: string | null;
    recurrence_enabled: boolean;
    recurrence_interval: number;
    recurrence_unit: AppointmentRecurrenceUnit;
    recurrence_count: number;
};
type DraftSource = {
    title: string;
    description: string | null;
    location: string;
    appointment_date: string;
    start_time: string | null;
    duration: number | null;
    reminder_preset: AppointmentReminder;
    vendor: { id: string } | null;
    effective_status?: AppointmentStatus;
};
export type UpdateAppointmentInput = {
    title?: string;
    description?: string | null;
    location?: string;
    appointment_date?: string;
    start_time?: string | null;
    duration?: number | null;
    reminder_preset?: AppointmentReminder;
    wedding_vendor_id?: string | null;
};
export type CreateAppointmentInput = Required<UpdateAppointmentInput> & {
    recurrence_enabled: boolean;
    recurrence_interval?: number;
    recurrence_unit?: AppointmentRecurrenceUnit;
    recurrence_count?: number;
};

export function appointmentDraft(
    appointment: DraftSource | null,
): AppointmentDraft {
    return {
        title: appointment?.title ?? '',
        description: appointment?.description ?? '',
        location: appointment?.location ?? '',
        appointment_date: appointment?.appointment_date ?? '',
        includeTime: appointment?.start_time != null,
        start_time: appointment?.start_time ?? '',
        duration: appointment?.duration?.toString() ?? '',
        reminder_preset: appointment?.reminder_preset ?? 'none',
        cancelled: appointment?.effective_status === 'cancelled',
        wedding_vendor_id: appointment?.vendor
            ? resourceId(appointment.vendor.id)
            : null,
        recurrence_enabled: false,
        recurrence_interval: 1,
        recurrence_unit: 'day',
        recurrence_count: 2,
    };
}

function civilDate(value: string): Date {
    if (!/^[1-9]\d{3}-\d{2}-\d{2}$/.test(value))
        throw new Error('appointment_date: Tanggal tidak valid.');
    const parsed = new Date(`${value}T00:00:00Z`);
    if (
        !Number.isFinite(parsed.getTime()) ||
        parsed.toISOString().slice(0, 10) !== value
    ) {
        throw new Error('appointment_date: Tanggal tidak valid.');
    }
    return parsed;
}

function fields(draft: AppointmentDraft): Required<UpdateAppointmentInput> {
    civilDate(draft.appointment_date);
    const title = draft.title.trim(),
        location = draft.location.trim();
    if (!title || Array.from(title).length > 255)
        throw new Error('title: Judul wajib diisi, maksimal 255 karakter.');
    if (!location || Array.from(location).length > 255)
        throw new Error('location: Lokasi wajib diisi, maksimal 255 karakter.');
    let time: string | null = null,
        duration: number | null = null;
    if (draft.includeTime) {
        if (!/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/.test(draft.start_time))
            throw new Error('start_time: Waktu tidak valid.');
        time =
            draft.start_time.length === 5
                ? `${draft.start_time}:00`
                : draft.start_time;
        if (draft.duration !== '') {
            if (
                !/^\d+$/.test(draft.duration) ||
                Number(draft.duration) < 1 ||
                Number(draft.duration) > 1440
            )
                throw new Error('duration: Durasi harus 1–1440 menit.');
            duration = Number(draft.duration);
        }
    }
    if (!canonicalAppointmentReminders.includes(draft.reminder_preset))
        throw new Error('reminder_preset: Pengingat tidak valid.');
    const timedOnly = [
        'at_start',
        'minutes_5_before',
        'minutes_10_before',
        'minutes_15_before',
        'minutes_30_before',
        'hour_1_before',
        'hours_2_before',
    ];
    if (
        (!draft.includeTime && timedOnly.includes(draft.reminder_preset)) ||
        (draft.includeTime && draft.reminder_preset === 'on_day_0900')
    )
        throw new Error(
            'reminder_preset: Pilih pengingat yang sesuai dengan mode waktu.',
        );
    return {
        title,
        description: draft.description.trim() || null,
        location,
        appointment_date: draft.appointment_date,
        start_time: time,
        duration,
        reminder_preset: draft.reminder_preset,
        wedding_vendor_id:
            draft.wedding_vendor_id === null
                ? null
                : resourceId(draft.wedding_vendor_id),
    };
}

function recurrence(draft: AppointmentDraft): void {
    if (
        !Number.isInteger(draft.recurrence_interval) ||
        draft.recurrence_interval < 1 ||
        draft.recurrence_interval > 30
    )
        throw new Error('recurrence_interval: Interval harus 1–30.');
    if (
        !Number.isInteger(draft.recurrence_count) ||
        draft.recurrence_count < 2 ||
        draft.recurrence_count > 30
    )
        throw new Error('recurrence_count: Jumlah harus 2–30.');
    if (!['day', 'week', 'month'].includes(draft.recurrence_unit))
        throw new Error('recurrence_unit: Unit tidak valid.');
}

export function appointmentPayload(
    draft: AppointmentDraft,
    original: null,
): CreateAppointmentInput;
export function appointmentPayload(
    draft: AppointmentDraft,
    original: AppointmentDraft,
): UpdateAppointmentInput;
export function appointmentPayload(
    draft: AppointmentDraft,
    original: AppointmentDraft | null,
): CreateAppointmentInput | UpdateAppointmentInput;
export function appointmentPayload(
    draft: AppointmentDraft,
    original: AppointmentDraft | null,
): CreateAppointmentInput | UpdateAppointmentInput {
    const current = fields(draft);
    if (original) {
        const previous = fields(original);
        return Object.fromEntries(
            Object.entries(current).filter(
                ([key, value]) =>
                    value !== previous[key as keyof typeof previous],
            ),
        );
    }
    if (draft.recurrence_enabled) recurrence(draft);
    return {
        ...current,
        recurrence_enabled: draft.recurrence_enabled,
        ...(draft.recurrence_enabled
            ? {
                  recurrence_interval: draft.recurrence_interval,
                  recurrence_unit: draft.recurrence_unit,
                  recurrence_count: draft.recurrence_count,
              }
            : {}),
    };
}

const focusableErrorFields = [
    'title',
    'description',
    'appointment_date',
    'start_time',
    'recurrence_interval',
    'recurrence_count',
    'duration',
    'location',
    'wedding_vendor_id',
] as const;

const alertErrorFields = [
    'recurrence_unit',
    'reminder_preset',
    'appointment',
] as const;

export function appointmentErrorFocusSelector(
    errors: Record<string, string>,
): string | null {
    const field = focusableErrorFields.find((name) => errors[name]);
    if (field) return `[role="dialog"] #${field}`;
    const alert = alertErrorFields.find((name) => errors[name]);
    return alert ? `[role="dialog"] [data-appointment-error="${alert}"]` : null;
}

export function appointmentReturnFocusSelector(wedding: string): string {
    return `[data-appointment-return-focus="${resourceId(wedding)}"]`;
}

export function appointmentQuery(
    filters: Record<string, unknown>,
): Record<string, string | number> {
    const status = canonicalAppointmentStatuses.includes(
        filters.status as AppointmentStatus,
    )
        ? (filters.status as AppointmentStatus)
        : 'all';
    const query: Record<string, string | number> = {};
    if (status === 'all')
        query.classification =
            filters.classification === 'history' ? 'history' : 'active';
    query.q =
        typeof filters.q === 'string'
            ? Array.from(filters.q.trim()).slice(0, 255).join('')
            : '';
    query.status = status;
    query.sort = [
        'title',
        'created_at',
        'appointment_date',
        'duration',
    ].includes(String(filters.sort))
        ? String(filters.sort)
        : 'default';
    query.direction =
        query.sort !== 'default' && filters.direction === 'desc'
            ? 'desc'
            : 'asc';
    query.page =
        typeof filters.page === 'number' &&
        Number.isInteger(filters.page) &&
        filters.page >= 1 &&
        filters.page <= 1000000
            ? filters.page
            : 1;
    query.per_page = [15, 30, 50, 100].includes(Number(filters.per_page))
        ? Number(filters.per_page)
        : 15;
    return query;
}

export function appointmentSort(token: string): [string, 'asc' | 'desc'] {
    const sorts: Record<string, [string, 'asc' | 'desc']> = {
        title_asc: ['title', 'asc'],
        title_desc: ['title', 'desc'],
        date_newewst: ['created_at', 'desc'],
        date_oldest: ['created_at', 'asc'],
        start_date_asc: ['appointment_date', 'asc'],
        start_date_desc: ['appointment_date', 'desc'],
        duration_asc: ['duration', 'asc'],
        duration_desc: ['duration', 'desc'],
    };
    return sorts[token] ?? ['default', 'asc'];
}

export type PreviewOccurrence = {
    sequence: number;
    appointment_date: string;
    due_at: string | null;
    expired: boolean;
    eligible: boolean;
    warning: string | null;
};

export function appointmentPreview(
    draft: AppointmentDraft,
    now: Date,
): PreviewOccurrence[] {
    try {
        fields({
            ...draft,
            title: 'Preview',
            location: 'Preview',
            wedding_vendor_id: null,
        });
        if (draft.recurrence_enabled) recurrence(draft);
        const anchor = civilDate(draft.appointment_date);
        const count = draft.recurrence_enabled ? draft.recurrence_count : 1;
        const elapsed: Partial<Record<AppointmentReminder, number>> = {
            at_start: 0,
            minutes_5_before: 5,
            minutes_10_before: 10,
            minutes_15_before: 15,
            minutes_30_before: 30,
            hour_1_before: 60,
            hours_2_before: 120,
        };
        const calendar: Partial<Record<AppointmentReminder, number>> = {
            on_day_0900: 0,
            day_before_0900: 1,
            two_days_before_0900: 2,
            week_before_0900: 7,
        };
        return Array.from({ length: count }, (_, index) => {
            const date = new Date(anchor.getTime()),
                offset = index * draft.recurrence_interval;
            if (draft.recurrence_unit === 'month') {
                date.setUTCDate(1);
                date.setUTCMonth(anchor.getUTCMonth() + offset);
                const last = new Date(date.getTime());
                last.setUTCMonth(last.getUTCMonth() + 1, 0);
                date.setUTCDate(
                    Math.min(anchor.getUTCDate(), last.getUTCDate()),
                );
            } else
                date.setUTCDate(
                    anchor.getUTCDate() +
                        offset * (draft.recurrence_unit === 'week' ? 7 : 1),
                );
            const day = date.toISOString().slice(0, 10);
            civilDate(day);
            let due: Date | null = null;
            const minutes = elapsed[draft.reminder_preset],
                days = calendar[draft.reminder_preset];
            if (minutes !== undefined) {
                const time =
                    draft.start_time.length === 5
                        ? `${draft.start_time}:00`
                        : draft.start_time;
                due = new Date(
                    new Date(`${day}T${time}+07:00`).getTime() -
                        minutes * 60000,
                );
            } else if (days !== undefined) {
                date.setUTCDate(date.getUTCDate() - days);
                due = new Date(
                    `${date.toISOString().slice(0, 10)}T09:00:00+07:00`,
                );
            }
            const expired = due !== null && due.getTime() < now.getTime();
            const due_at =
                due === null
                    ? null
                    : `${new Date(due.getTime() + 7 * 3600000).toISOString().slice(0, 19)}+07:00`;
            return {
                sequence: index + 1,
                appointment_date: day,
                due_at,
                expired,
                eligible: due !== null && !expired && !draft.cancelled,
                warning: expired ? 'reminder_expired' : null,
            };
        });
    } catch {
        return [];
    }
}
