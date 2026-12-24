/**
 * Wire contracts for the Event Management integration surface.
 *
 * These mirror the backend serializers (SerializeEventData and the
 * list/detail projections in ListEvents). Keep them separate from the
 * legacy prototype shapes in `types/project/event.ts`.
 */

export type EventStatusValue =
    | 'Draft'
    | 'Scheduled'
    | 'Completed'
    | 'Cancelled';

export type EventWarning = {
    code: string;
    message: string;
    fields: string[];
    related_ids: number[];
};

export type EventPermissions = {
    view_deleted: boolean;
    create: boolean;
    update: boolean;
    schedule: boolean;
    cancel: boolean;
    reopen: boolean;
    delete: boolean;
    restore: boolean;
    manage_rundown: boolean;
};

export type EventWire = {
    id: number;
    title: string;
    description: string | null;
    /** ISO8601 instant with a WIB (+07:00) offset, or null. Seconds precision. */
    start_at: string | null;
    end_at: string | null;
    location: string | null;
    /** Effective status computed by the server; safe to display. */
    status: EventStatusValue;
    /** Persisted lifecycle status; never authoritative on its own. */
    persisted_status: EventStatusValue;
    cancellation_reason: string | null;
    deleted_at: string | null;
    version: number;
    permissions: EventPermissions;
};

export type EventListRow = EventWire & {
    warnings: EventWarning[];
};

export type EventIndexMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

export type EventPaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
    page?: number;
};

export type EventIndexFilters = {
    deleted: 'active' | 'only';
    status: EventStatusValue | null;
    per_page: number;
    page?: number;
};

export type EventIndexProps = {
    /** Numeric wire compatibility only; never use for authorization or URLs. */
    weddingId: number;
    timezone: string;
    /** Server clock as an ISO8601 Asia/Jakarta instant. */
    serverNow: string;
    events: {
        data: EventListRow[];
        links: EventPaginationLink[];
        meta: EventIndexMeta;
    };
    filters: EventIndexFilters;
    permissions: {
        create: boolean;
        view_deleted: boolean;
    };
};

export type RundownWire = {
    id: number;
    activity_name: string;
    description: string | null;
    /** ISO8601 Asia/Jakarta instant or null; seconds precision. */
    start_at: string | null;
    end_at: string | null;
    permissions: {
        update: boolean;
        delete: boolean;
    };
};

export type EventShowProps = {
    weddingId: number;
    timezone: string;
    serverNow: string;
    event: EventWire;
    rundown: {
        scheduled: RundownWire[];
        unscheduled: RundownWire[];
    };
    warnings: EventWarning[];
    listReturn?: Record<string, string | number>;
};
