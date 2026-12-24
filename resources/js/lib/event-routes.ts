import {
    index as eventsIndex,
    show as eventShow,
} from '@/routes/weddings/events';
import { show as eventDeletedShow } from '@/routes/weddings/events/deleted';
import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import type { RouteDefinition } from '@/wayfinder';

const MAX_UINT64 = 18446744073709551615n;

/**
 * Wedding identifiers travel as exact decimal strings. They may exceed
 * Number.MAX_SAFE_INTEGER, so never round-trip them through `number`.
 */
export function assertWeddingIdString(
    value: string,
    label = 'wedding',
): string {
    if (!/^[1-9]\d*$/.test(value)) {
        throw new Error(
            `The ${label} identifier is not a valid positive decimal integer.`,
        );
    }
    if (value.length > 20 || BigInt(value) > MAX_UINT64) {
        throw new Error(
            `The ${label} identifier exceeds the supported unsigned integer range.`,
        );
    }

    return value;
}

/**
 * Event, Rundown child and lock_version travel as JSON integers and must
 * round-trip exactly through JavaScript. Anything outside the safe integer
 * range is rejected explicitly instead of being rounded silently.
 */
export function assertSafeNumericId(value: unknown, label: string): number {
    if (
        typeof value !== 'number' ||
        !Number.isSafeInteger(value) ||
        value < 0
    ) {
        throw new Error(`The ${label} identifier is not a safe integer.`);
    }

    return value;
}

const eventsIndexUrl = withStringRouteIds(eventsIndex.url);
const eventShowUrl = withStringRouteIds(eventShow.url);
const eventDeletedShowUrl = withStringRouteIds(eventDeletedShow.url);

export function eventsIndexRoute(
    wedding: string,
    query?: Record<string, string | number>,
): RouteDefinition<'get'> {
    return {
        method: 'get',
        url: eventsIndexUrl(
            { wedding: assertWeddingIdString(wedding) },
            query ? { query } : undefined,
        ),
    };
}

export function eventShowRoute(
    wedding: string,
    event: number,
    query?: Record<string, string | number>,
): RouteDefinition<'get'> {
    return {
        method: 'get',
        url: eventShowUrl({
            wedding: assertWeddingIdString(wedding),
            event: assertSafeNumericId(event, 'event'),
        }, query ? { query } : undefined),
    };
}

export function eventDeletedShowRoute(
    wedding: string,
    deletedEvent: number,
    query?: Record<string, string | number>,
): RouteDefinition<'get'> {
    return {
        method: 'get',
        url: eventDeletedShowUrl({
            wedding: assertWeddingIdString(wedding),
            deletedEvent: assertSafeNumericId(deletedEvent, 'event'),
        }, query ? { query } : undefined),
    };
}
