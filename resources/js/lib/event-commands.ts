import {
    store as eventsStore,
    update as eventsUpdate,
    schedule as eventsSchedule,
    reschedule as eventsReschedule,
    cancel as eventsCancel,
    reopen as eventsReopen,
    destroy as eventsDestroy,
    restore as eventsRestore,
} from '@/routes/weddings/events';
import {
    store as rundownStore,
    update as rundownUpdate,
    destroy as rundownDestroy,
} from '@/routes/weddings/events/rundown-items';
import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { assertSafeNumericId, assertWeddingIdString } from '@/lib/event-routes';

export type EventCommand =
    | { kind: 'create'; intent: 'draft' | 'schedule' }
    | { kind: 'update'; event: number }
    | { kind: 'schedule'; event: number }
    | { kind: 'reschedule'; event: number }
    | { kind: 'cancel'; event: number }
    | { kind: 'reopen'; event: number }
    | { kind: 'delete'; event: number }
    | { kind: 'restore'; deletedEvent: number }
    | { kind: 'rundown_create'; event: number }
    | { kind: 'rundown_update'; event: number; rundownItem: number }
    | { kind: 'rundown_delete'; event: number; rundownItem: number };

export type EventScope = {
    wedding: string;
    cycle: string;
    version?: number;
};

export type EventVisit = {
    method: 'post' | 'patch' | 'delete';
    url: string;
    data: Record<string, unknown>;
};

export type EventFeedback = {
    operation: string;
    result: string;
    version?: number;
};

export type EventConfirmation = {
    required: boolean;
    warnings: {
        code: string;
        message: string;
        fields: string[];
        related_ids: number[];
    }[];
    fingerprint: string;
};

export function operationForCommand(kind: EventCommand['kind']): string {
    return kind;
}

const MAX_UINT64 = 18446744073709551615n;

export function assertCycleString(value: string): string {
    if (!/^[1-9]\d*$/.test(value)) {
        throw new Error(
            'The planning cycle must be a canonical unsigned decimal string.',
        );
    }
    if (value.length > 20 || BigInt(value) > MAX_UINT64) {
        throw new Error(
            'The planning cycle exceeds the supported unsigned integer range.',
        );
    }

    return value;
}

const FINGERPRINT_COMMANDS = new Set([
    'create',
    'update',
    'schedule',
    'reschedule',
    'cancel',
    'rundown_create',
    'rundown_update',
]);

const FORBIDDEN_FIELD_KEYS = new Set([
    'expected_cycle',
    'expected_version',
    'acknowledged_warning_fingerprint',
    'wedding_id',
    'weddingId',
    'event_id',
    'eventId',
    'rundown_item_id',
    'status',
    'persisted_status',
    'deleted_at',
    'lock_version',
    'role',
    'permissions',
    'intent',
    'confirmed',
]);

const EVENT_FIELDS = [
    'title',
    'description',
    'location',
    'start_at',
    'end_at',
] as const;
const CHILD_FIELDS = [
    'activity_name',
    'description',
    'start_at',
    'end_at',
] as const;

function confirmDestructive(
    fields: Record<string, unknown>,
    message: string,
): { confirmed: true } {
    for (const key of Object.keys(fields)) {
        if (key === 'confirmed') {
            continue;
        }
        if (FORBIDDEN_FIELD_KEYS.has(key)) {
            throw new TypeError(`Forbidden command field: ${key}`);
        }
        throw new TypeError(`Unsupported command field: ${key}`);
    }
    if (fields.confirmed !== true) {
        throw new TypeError(message);
    }

    return { confirmed: true };
}

function pickFields(
    fields: Record<string, unknown>,
    allowed: readonly string[],
): Record<string, unknown> {
    const out: Record<string, unknown> = {};
    for (const [key, value] of Object.entries(fields)) {
        if (FORBIDDEN_FIELD_KEYS.has(key)) {
            throw new TypeError(`Forbidden command field: ${key}`);
        }
        if (allowed.includes(key)) {
            out[key] = value;
        }
    }

    return out;
}

function sanitizeRundownItems(
    value: unknown,
): { id: number; start_at: string | null; end_at: string | null }[] {
    if (value === undefined) {
        return [];
    }
    if (!Array.isArray(value)) {
        throw new TypeError('rundown_items must be an array.');
    }

    return value.map((entry, index) => {
        if (
            typeof entry !== 'object' ||
            entry === null ||
            Array.isArray(entry)
        ) {
            throw new TypeError(`rundown_items[${index}] must be an object.`);
        }
        const { id, start_at, end_at, ...rest } = entry as Record<
            string,
            unknown
        >;
        if (Object.keys(rest).length > 0) {
            throw new TypeError(
                `rundown_items[${index}] carries unsupported keys.`,
            );
        }
        if (typeof start_at !== 'string' && start_at !== null) {
            throw new TypeError(
                `rundown_items[${index}].start_at must be a string or null.`,
            );
        }
        if (typeof end_at !== 'string' && end_at !== null) {
            throw new TypeError(
                `rundown_items[${index}].end_at must be a string or null.`,
            );
        }

        return {
            id: assertSafeNumericId(id, `rundown_items[${index}].id`),
            start_at,
            end_at,
        };
    });
}

const routes = {
    store: withStringRouteIds(eventsStore.url),
    update: withStringRouteIds(eventsUpdate.url),
    schedule: withStringRouteIds(eventsSchedule.url),
    reschedule: withStringRouteIds(eventsReschedule.url),
    cancel: withStringRouteIds(eventsCancel.url),
    reopen: withStringRouteIds(eventsReopen.url),
    destroy: withStringRouteIds(eventsDestroy.url),
    restore: withStringRouteIds(eventsRestore.url),
    rundownStore: withStringRouteIds(rundownStore.url),
    rundownUpdate: withStringRouteIds(rundownUpdate.url),
    rundownDestroy: withStringRouteIds(rundownDestroy.url),
};

const FINGERPRINT_PATTERN = /^[0-9a-f]{64}$/;

export function buildEventVisit(
    command: EventCommand,
    scope: EventScope,
    fields: Record<string, unknown>,
    options?: { acknowledgedWarningFingerprint?: string },
): EventVisit {
    const wedding = assertWeddingIdString(scope.wedding);
    const cycle = assertCycleString(scope.cycle);
    const fingerprint = options?.acknowledgedWarningFingerprint;
    if (fingerprint !== undefined && !FINGERPRINT_PATTERN.test(fingerprint)) {
        throw new TypeError(
            'The warning fingerprint is not a 64-character hex digest.',
        );
    }

    const isCreate = command.kind === 'create';
    const version = isCreate
        ? undefined
        : assertSafeNumericId(scope.version, 'expected_version');

    const base: Record<string, unknown> = { expected_cycle: cycle };
    if (!isCreate) {
        base.expected_version = version;
    }

    if (fingerprint !== undefined) {
        if (!FINGERPRINT_COMMANDS.has(command.kind)) {
            throw new TypeError(
                `Command ${command.kind} does not accept a warning fingerprint.`,
            );
        }
        base.acknowledged_warning_fingerprint = fingerprint;
    }

    const eventId = (value: number) => assertSafeNumericId(value, 'event');

    switch (command.kind) {
        case 'create': {
            const data = {
                ...base,
                ...pickFields(fields, EVENT_FIELDS),
                intent: command.intent,
            };

            return { method: 'post', url: routes.store({ wedding }), data };
        }
        case 'update':
            return {
                method: 'patch',
                url: routes.update({ wedding, event: eventId(command.event) }),
                data: { ...base, ...pickFields(fields, EVENT_FIELDS) },
            };
        case 'schedule':
            return {
                method: 'post',
                url: routes.schedule({
                    wedding,
                    event: eventId(command.event),
                }),
                data: { ...base, ...pickFields(fields, EVENT_FIELDS) },
            };
        case 'reschedule': {
            const picked = pickFields(fields, ['start_at', 'end_at']);
            if ('rundown_items' in fields) {
                const items = sanitizeRundownItems(fields.rundown_items);
                if (items.length > 0) {
                    picked.rundown_items = items;
                }
            }

            return {
                method: 'post',
                url: routes.reschedule({
                    wedding,
                    event: eventId(command.event),
                }),
                data: { ...base, ...picked },
            };
        }
        case 'cancel':
            return {
                method: 'post',
                url: routes.cancel({ wedding, event: eventId(command.event) }),
                data: {
                    ...base,
                    ...pickFields(fields, ['cancellation_reason']),
                },
            };
        case 'reopen':
            return {
                method: 'post',
                url: routes.reopen({ wedding, event: eventId(command.event) }),
                data: { ...base, ...pickFields(fields, []) },
            };
        case 'delete': {
            const picked = confirmDestructive(
                fields,
                'Deleting an Event requires confirmed: true.',
            );

            return {
                method: 'delete',
                url: routes.destroy({ wedding, event: eventId(command.event) }),
                data: { ...base, ...picked },
            };
        }
        case 'restore': {
            const deletedEvent = assertSafeNumericId(
                command.deletedEvent,
                'deletedEvent',
            );

            return {
                method: 'post',
                url: routes.restore({ wedding, deletedEvent }),
                data: { ...base, ...pickFields(fields, []) },
            };
        }
        case 'rundown_create':
            return {
                method: 'post',
                url: routes.rundownStore({
                    wedding,
                    event: eventId(command.event),
                }),
                data: { ...base, ...pickFields(fields, CHILD_FIELDS) },
            };
        case 'rundown_update': {
            const rundownItem = assertSafeNumericId(
                command.rundownItem,
                'rundownItem',
            );

            return {
                method: 'patch',
                url: routes.rundownUpdate({
                    wedding,
                    event: eventId(command.event),
                    rundownItem,
                }),
                data: { ...base, ...pickFields(fields, CHILD_FIELDS) },
            };
        }
        case 'rundown_delete': {
            const rundownItem = assertSafeNumericId(
                command.rundownItem,
                'rundownItem',
            );
            const picked = confirmDestructive(
                fields,
                'Deleting a Rundown item requires confirmed: true.',
            );

            return {
                method: 'delete',
                url: routes.rundownDestroy({
                    wedding,
                    event: eventId(command.event),
                    rundownItem,
                }),
                data: { ...base, ...picked },
            };
        }
    }
}

export type EventVisitPage =
    | {
          url?: string;
          /** Inertia v3 carries flash on the page object itself (not under props). */
          flash?: {
              event_feedback?: EventFeedback | null;
              event_confirmation?: EventConfirmation | null;
          } | null;
          props?: {
              errors?: Record<string, string> | null;
              flash?: {
                  event_feedback?: EventFeedback | null;
                  event_confirmation?: EventConfirmation | null;
              } | null;
              navigationContext?: {
                  weddingId?: string | null;
                  planningCycleVersion?: string | null;
              } | null;
          } | null;
      }
    | null
    | undefined;

export type EventOutcome =
    | { kind: 'saved'; feedback: EventFeedback }
    | { kind: 'warning'; confirmation: EventConfirmation }
    | { kind: 'invalid'; errors: Record<string, string> }
    | { kind: 'conflict'; message: string }
    | { kind: 'cycle'; message?: string }
    | { kind: 'uncertain'; reason?: string };

export type AttemptContext = {
    command: EventCommand;
    wedding: string;
    cycle: string;
};

/**
 * Classify what came back from the wire. Redirects are HTTP successes, so
 * the payload itself decides: explicit feedback wins first, then the
 * confirmation challenge, then errors; anything unidentifiable is uncertain
 * and must never be reported as saved.
 */
export function classifyOutcome(
    page: EventVisitPage,
    attempt: AttemptContext,
): EventOutcome {
    const props = page?.props ?? null;
    const flash = page?.flash ?? props?.flash ?? null;
    const context = props?.navigationContext ?? null;
    if (
        context?.planningCycleVersion &&
        context.planningCycleVersion !== attempt.cycle
    ) {
        return { kind: 'cycle' };
    }
    const errors = props?.errors ?? null;
    if (errors && Object.keys(errors).length > 0) {
        if (typeof errors.conflict === 'string') {
            return { kind: 'conflict', message: errors.conflict };
        }
        if (typeof errors.expected_cycle === 'string') {
            // The server also uses expected_cycle for format validation; the
            // client never sends a malformed cycle, so fail closed as stale.
            return { kind: 'cycle', message: errors.expected_cycle };
        }

        return { kind: 'invalid', errors };
    }
    const feedback = flash?.event_feedback ?? null;
    if (
        feedback &&
        typeof feedback === 'object' &&
        feedback.operation === operationForCommand(attempt.command.kind)
    ) {
        if (
            typeof context?.weddingId === 'string' &&
            context.weddingId === attempt.wedding
        ) {
            return { kind: 'saved', feedback };
        }

        return { kind: 'uncertain', reason: 'feedback-scope-mismatch' };
    }
    const confirmation = flash?.event_confirmation ?? null;
    if (confirmation?.required) {
        return { kind: 'warning', confirmation };
    }

    return { kind: 'uncertain' };
}

/** Classify an Inertia onError payload; the page itself is not provided there. */
export function classifyErrorPayload(
    errors: Record<string, string>,
): EventOutcome {
    if (typeof errors.conflict === 'string') {
        return { kind: 'conflict', message: errors.conflict };
    }
    if (typeof errors.expected_cycle === 'string') {
        return { kind: 'cycle', message: errors.expected_cycle };
    }

    return { kind: 'invalid', errors };
}
