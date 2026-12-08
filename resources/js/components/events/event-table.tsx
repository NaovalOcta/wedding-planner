import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { EventStatusBadge } from '@/components/events/event-status-badge';
import { eventDeletedShowRoute, eventShowRoute } from '@/lib/event-routes';
import { formatWibDateTime } from '@/lib/event-datetime';
import type { EventListRow } from '@/types/events';

type EventTableProps = {
    events: EventListRow[];
    /** Exact string Wedding identifier from the navigation scope. */
    weddingId: string;
    listReturn?: Record<string, string | number>;
};

/** Server-backed table. Rows are ordered by the server; do not re-sort. */
export function EventTable({ events, weddingId, listReturn }: EventTableProps) {
    return (
        <div className="border-border bg-card w-full overflow-x-auto rounded-xl border shadow-sm">
            <table className="w-full min-w-3xl text-left text-sm">
                <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                    <tr>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Title
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Jadwal (WIB)
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Status
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Lokasi
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            <span className="sr-only">Buka</span>
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-border divide-y">
                    {events.map((event) => {
                        const href = event.deleted_at
                            ? eventDeletedShowRoute(weddingId, event.id, listReturn).url
                            : eventShowRoute(weddingId, event.id, listReturn).url;

                        return (
                            <tr
                                key={event.id}
                                className="hover:bg-muted/30 transition-colors"
                            >
                                <td className="max-w-xs px-4 py-3 align-top">
                                    <Link
                                        href={href}
                                        className="text-foreground font-medium hover:underline"
                                    >
                                        {event.title}
                                    </Link>
                                    {event.description ? (
                                        <p className="text-muted-foreground mt-1 line-clamp-1 text-xs">
                                            {event.description}
                                        </p>
                                    ) : null}
                                </td>
                                <td className="text-muted-foreground px-4 py-3 align-top">
                                    {event.start_at ? (
                                        <span className="tabular-nums">
                                            {formatWibDateTime(event.start_at)}
                                            {event.end_at ? (
                                                <>
                                                    {' '}
                                                    –{' '}
                                                    {formatWibDateTime(
                                                        event.end_at,
                                                    )}
                                                </>
                                            ) : null}
                                        </span>
                                    ) : (
                                        <span>Belum dijadwalkan</span>
                                    )}
                                </td>
                                <td className="px-4 py-3 align-top">
                                    <EventStatusBadge status={event.status} />
                                </td>
                                <td className="text-muted-foreground max-w-52 px-4 py-3 align-top">
                                    <span className="line-clamp-2">
                                        {event.location ?? '—'}
                                    </span>
                                </td>
                                <td className="text-muted-foreground px-4 py-3 align-top">
                                    <Link
                                        href={href}
                                        aria-label={`Buka ${event.title}`}
                                        className="hover:text-foreground inline-flex rounded p-1"
                                    >
                                        <ChevronRight
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
