import type { EventStatusValue } from '@/types/events';

const STATUS_STYLE: Record<EventStatusValue, string> = {
    Draft: 'bg-slate-600 text-white',
    Scheduled: 'bg-blue-600 text-white',
    Completed: 'bg-emerald-600 text-white',
    Cancelled: 'bg-red-600 text-white',
};

/**
 * Effective-status badge. Always render the server-provided effective
 * `status`; never derive it from the browser clock.
 */
export function EventStatusBadge({ status }: { status: EventStatusValue }) {
    return (
        <span
            className={`inline-flex items-center rounded-full px-3 py-0.5 text-xs font-medium ${STATUS_STYLE[status]}`}
            data-status={status}
        >
            {status}
        </span>
    );
}
