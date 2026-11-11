export type {
    AppointmentDraft,
    AppointmentReminder,
    AppointmentRecurrenceUnit,
    AppointmentStatus,
    CreateAppointmentInput,
    UpdateAppointmentInput,
    PreviewOccurrence,
} from '../../lib/appointment';

export type AppointmentFilters = {
    classification: 'active' | 'history' | null;
    q: string;
    status: 'all' | import('../../lib/appointment').AppointmentStatus;
    sort: 'default' | 'title' | 'created_at' | 'appointment_date' | 'duration';
    direction: 'asc' | 'desc';
    page: number;
    per_page: 15 | 30 | 50 | 100;
};

export type AppointmentOccurrence = {
    id: string;
    title: string;
    description: string | null;
    location: string;
    appointment_date: string;
    start_time: string | null;
    duration: number | null;
    kind: 'standalone' | 'recurring';
    recurrence_group_id: string | null;
    recurrence_sequence: number | null;
    vendor: { id: string; vendor_name: string } | null;
    effective_status: import('../../lib/appointment').AppointmentStatus;
    reminder_preset: import('../../lib/appointment').AppointmentReminder;
    reminder: {
        due_at: string | null;
        expired: boolean;
        eligible: boolean;
        warning: string | null;
    };
    created_at: string | null;
    updated_at: string | null;
};

export type AppointmentOccurrenceDetail = AppointmentOccurrence & {
    permissions: {
        update: boolean;
        cancel: boolean;
        delete: boolean;
        delete_individual: boolean;
        delete_group: boolean;
    };
};

export type AppointmentGroupSummary = {
    id: string;
    kind: 'recurring';
    anchor_date: string;
    recurrence_interval: number;
    recurrence_unit: import('../../lib/appointment').AppointmentRecurrenceUnit;
    requested_count: number;
    surviving_count: number;
    permissions: { delete: boolean };
};

export type AppointmentGroupDetail = AppointmentGroupSummary & {
    occurrences: AppointmentOccurrenceDetail[];
};

export type AppointmentCard = {
    key: string;
    kind: 'standalone' | 'recurring';
    group_id: string | null;
    classification: 'active' | 'history';
    surviving_count: number;
    match: { representative_matches: boolean } | null;
    representative: AppointmentOccurrence;
    permissions: { update: boolean; cancel: boolean; delete: boolean };
};

export type AppointmentPage<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};

export type AppointmentManagementProps = {
    weddingId: string;
    appointments: AppointmentPage<AppointmentCard>;
    filters: AppointmentFilters;
    permissions: { create: boolean };
    assessedAt: string;
    statistics: {
        total: number;
        upcoming: number;
        ongoing: number;
        completed: number;
        cancelled: number;
    };
    nearestAppointments: AppointmentOccurrenceDetail[];
    appointment?: AppointmentOccurrenceDetail;
    group?: AppointmentGroupDetail;
    recurrenceGroupSummary?: AppointmentGroupSummary | null;
    vendorSelector?: AppointmentPage<{
        id: string;
        vendor_name: string;
        budget_category: { id: string; name: string };
        booking_status: string;
        priority: string;
    }>;
};
