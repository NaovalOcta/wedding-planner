import type { ChecklistRead } from '../types/project/checklist';
import type { TaskRead } from '../types/project/task';

export function compareIds(a: string, b: string): number {
    return a.length - b.length || (a < b ? -1 : a > b ? 1 : 0);
}
export function compareNullable(
    a: string | number | null,
    b: string | number | null,
    direction = 1,
): number {
    if (a === null) return b === null ? 0 : 1;
    if (b === null) return -1;
    return (a < b ? -1 : a > b ? 1 : 0) * direction;
}
export function displayDate(value: string | null): string {
    if (!value) return '━';
    const date = new Date(
        value.length === 10 ? `${value}T00:00:00+07:00` : value,
    );
    return Number.isNaN(date.getTime())
        ? '━'
        : date.toLocaleDateString('id-ID', {
              year: 'numeric',
              month: 'short',
              day: 'numeric',
              timeZone: 'Asia/Jakarta',
          });
}
export function statusLabel(status: string): string {
    return status === 'in_progress'
        ? 'in progress'
        : status === 'cancelled'
          ? 'canceled'
          : status;
}
export function queryRecords<T extends ChecklistRead | TaskRead>(
    records: T[],
    query: string,
    filter: string,
    sort: string,
    businessDate: string,
): T[] {
    const priority = { low: 1, medium: 2, high: 3 };
    const collator = new Intl.Collator('id-ID', { sensitivity: 'base' });
    const due = (r: T) =>
        'summary' in r ? r.summary.active_due_date : r.due_date;
    const rank = (r: T) => {
        const p = 'summary' in r ? r.summary.active_priority : r.priority;
        return p ? priority[p] : null;
    };
    const stamp = (r: T) => {
        const n = r.created_at ? Date.parse(r.created_at) : NaN;
        return Number.isNaN(n) ? null : n;
    };
    const normalized =
        filter === 'in progress'
            ? 'in_progress'
            : filter === 'canceled'
              ? 'cancelled'
              : filter;
    return records
        .filter((r) => {
            if (
                !`${r.title} ${r.description ?? ''}`
                    .toLocaleLowerCase('id-ID')
                    .includes(query.toLocaleLowerCase('id-ID'))
            )
                return false;
            if (normalized === 'all') return true;
            if (normalized === 'overdue')
                return 'summary' in r
                    ? r.summary.has_overdue
                    : ['todo', 'in_progress'].includes(r.status) &&
                          r.due_date < businessDate;
            if (
                normalized === 'low' ||
                normalized === 'medium' ||
                normalized === 'high'
            )
                return 'summary' in r
                    ? r.summary.priority_matches[normalized]
                    : r.priority === normalized;
            return (
                ('summary' in r ? r.summary.status : r.status) === normalized
            );
        })
        .sort((a, b) => {
            const title = collator.compare(
                a.title.normalize('NFC'),
                b.title.normalize('NFC'),
            );
            let primary = 0;
            if (sort.startsWith('due_date'))
                primary = compareNullable(
                    due(a),
                    due(b),
                    sort.endsWith('desc') ? -1 : 1,
                );
            else if (sort.startsWith('priority'))
                primary = compareNullable(
                    rank(a),
                    rank(b),
                    sort.endsWith('desc') ? -1 : 1,
                );
            else if (sort.startsWith('name'))
                primary = title * (sort.endsWith('desc') ? -1 : 1);
            else
                primary = compareNullable(
                    stamp(a),
                    stamp(b),
                    sort === 'oldest' ? 1 : -1,
                );
            if (primary) return primary;
            if (sort.startsWith('due_date'))
                return (
                    compareNullable(rank(a), rank(b), -1) ||
                    title ||
                    compareIds(a.id, b.id)
                );
            if (sort.startsWith('priority'))
                return (
                    compareNullable(due(a), due(b)) ||
                    title ||
                    compareIds(a.id, b.id)
                );
            return (
                title ||
                compareNullable(stamp(a), stamp(b), -1) ||
                compareIds(a.id, b.id)
            );
        });
}
export type ChildEntry<T> = {
    state: 'loading' | 'loaded' | 'error';
    controller: AbortController;
    data?: T;
    error?: string;
};
export class ChildReads<T = unknown> {
    entries = new Map<string, ChildEntry<T>>();
    changed: () => void;
    constructor(changed: () => void) {
        this.changed = changed;
    }
    clear(): void {
        for (const entry of this.entries.values()) entry.controller.abort();
        this.entries.clear();
        this.changed();
    }
    async load(
        id: string,
        read: (signal: AbortSignal) => Promise<T>,
    ): Promise<void> {
        const existing = this.entries.get(id);
        if (existing && existing.state !== 'error') return;
        const entry: ChildEntry<T> = {
            state: 'loading',
            controller: new AbortController(),
        };
        this.entries.set(id, entry);
        this.changed();
        try {
            const data = await read(entry.controller.signal);
            if (
                this.entries.get(id) !== entry ||
                entry.controller.signal.aborted
            )
                return;
            entry.data = data;
            entry.state = 'loaded';
        } catch (error) {
            if (
                this.entries.get(id) !== entry ||
                entry.controller.signal.aborted
            )
                return;
            entry.state = 'error';
            entry.error =
                error instanceof Error ? error.message : 'Gagal memuat Task.';
        }
        if (this.entries.get(id) === entry && !entry.controller.signal.aborted)
            this.changed();
    }
}

const historyTargets = new Set<string>();
let historyListenerInstalled = false;

/** CTM history entries must perform an authorized read instead of restoring cached permissions. */
export function registerAuthoritativeHistoryTargets(urls: string[]): void {
    if (typeof window === 'undefined') return;
    for (const url of urls)
        historyTargets.add(new URL(url, window.location.origin).pathname);
    if (historyListenerInstalled) return;
    historyListenerInstalled = true;
    window.addEventListener(
        'popstate',
        (event) => {
            if (!historyTargets.has(window.location.pathname)) return;
            event.stopImmediatePropagation();
            window.location.reload();
        },
        { capture: true },
    );
}
