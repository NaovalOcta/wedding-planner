export function dateOnly(value: string | null): string {
    if (!value) {
        return '—';
    }
    const date = new Date(`${value.slice(0, 10)}T00:00:00Z`);
    return Number.isNaN(date.getTime())
        ? '—'
        : date.toLocaleDateString('id-ID', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              timeZone: 'UTC',
          });
}

export function timestamp(value: string | null): string {
    if (!value) {
        return '—';
    }
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? '—'
        : date.toLocaleString('id-ID', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          });
}

export function checklistProgress(completed: number, total: number): string {
    return total === 0
        ? 'Belum ada Task'
        : `${completed}/${total} Tasks (${Math.round((completed / total) * 100)}%)`;
}
import type { ChecklistItem } from '../types/project/checklist';
import type { TaskItem } from '../types/project/checklist-task';

export function taskOrigin(
    component: string,
    checklistId?: number,
): string | null {
    if (component === 'checklists/index') return 'checklists.index';
    if (component === 'tasks/index') return 'tasks.index';
    return component === 'checklists/show' &&
        Number.isSafeInteger(checklistId) &&
        (checklistId ?? 0) > 0
        ? `checklists.show:${checklistId}`
        : null;
}

export function jakartaDate(date: Date): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
}

export function jakartaTimestampDate(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? '—'
        : date.toLocaleDateString('id-ID', {
              timeZone: 'Asia/Jakarta',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          });
}

const titleCollator = new Intl.Collator('id-ID', {
    sensitivity: 'base',
    numeric: false,
});
const priorities = { low: 1, medium: 2, high: 3 } as const;

function nullableCompare<T>(
    a: T | null,
    b: T | null,
    compare: (left: T, right: T) => number,
    direction = 1,
): number {
    if (a === null || b === null) return a === b ? 0 : a === null ? 1 : -1;
    return direction * compare(a, b);
}

export function visibleChecklists(
    rows: ChecklistItem[],
    query: string,
    filter: string,
    sort: string,
): ChecklistItem[] {
    const search = query.normalize('NFC').toLocaleLowerCase('id-ID');
    const title = (a: ChecklistItem, b: ChecklistItem) =>
        titleCollator.compare(
            a.title.normalize('NFC'),
            b.title.normalize('NFC'),
        );
    const created = (a: ChecklistItem, b: ChecklistItem) =>
        Date.parse(b.created_at) - Date.parse(a.created_at);
    const due = (a: ChecklistItem, b: ChecklistItem, direction = 1) =>
        nullableCompare(
            a.summary.active_due_date,
            b.summary.active_due_date,
            (x, y) => x.localeCompare(y),
            direction,
        );
    const priority = (a: ChecklistItem, b: ChecklistItem, direction = 1) =>
        nullableCompare(
            a.summary.active_priority,
            b.summary.active_priority,
            (x, y) => priorities[x] - priorities[y],
            direction,
        );
    return rows
        .filter((row) => {
            if (
                !`${row.title} ${row.description ?? ''}`
                    .normalize('NFC')
                    .toLocaleLowerCase('id-ID')
                    .includes(search)
            )
                return false;
            if (filter === 'all') return true;
            if (filter === 'overdue') return row.summary.has_overdue;
            if (filter === 'low' || filter === 'medium' || filter === 'high')
                return row.summary.priority_matches[filter];
            return row.summary.status === filter;
        })
        .toSorted((a, b) => {
            let primary = 0;
            if (sort === 'name_asc' || sort === 'name_desc')
                primary =
                    title(a, b) * (sort === 'name_desc' ? -1 : 1) ||
                    created(a, b);
            else if (sort === 'due_date_asc' || sort === 'due_date_desc')
                primary =
                    due(a, b, sort === 'due_date_desc' ? -1 : 1) ||
                    priority(a, b, -1) ||
                    title(a, b);
            else if (sort === 'priority_asc' || sort === 'priority_desc')
                primary =
                    priority(a, b, sort === 'priority_desc' ? -1 : 1) ||
                    due(a, b) ||
                    title(a, b);
            else
                primary =
                    (sort === 'oldest' ? -created(a, b) : created(a, b)) ||
                    title(a, b);
            return primary || a.id - b.id;
        });
}

export function visibleTasks(
    rows: TaskItem[],
    query: string,
    filter: string,
    sort: string,
    businessDate: string,
): TaskItem[] {
    const search = query.normalize('NFC').toLocaleLowerCase('id-ID');
    const title = (a: TaskItem, b: TaskItem) =>
        titleCollator.compare(
            a.title.normalize('NFC'),
            b.title.normalize('NFC'),
        );
    const created = (a: TaskItem, b: TaskItem) =>
        Date.parse(b.created_at) - Date.parse(a.created_at);
    const due = (a: TaskItem, b: TaskItem, direction = 1) =>
        nullableCompare(
            a.due_date?.slice(0, 10) ?? null,
            b.due_date?.slice(0, 10) ?? null,
            (x, y) => x.localeCompare(y),
            direction,
        );
    const priority = (a: TaskItem, b: TaskItem, direction = 1) =>
        nullableCompare(
            a.priority ?? null,
            b.priority ?? null,
            (x, y) => priorities[x] - priorities[y],
            direction,
        );
    return rows
        .filter((task) => {
            if (
                !`${task.title} ${task.description ?? ''}`
                    .normalize('NFC')
                    .toLocaleLowerCase('id-ID')
                    .includes(search)
            )
                return false;
            if (filter === 'all') return true;
            if (filter === 'overdue')
                return (
                    (task.status === 'todo' || task.status === 'in_progress') &&
                    !!task.due_date &&
                    task.due_date.slice(0, 10) < businessDate
                );
            return task.status === filter || task.priority === filter;
        })
        .toSorted((a, b) => {
            let result = 0;
            if (sort === 'name_asc' || sort === 'name_desc')
                result =
                    title(a, b) * (sort === 'name_desc' ? -1 : 1) ||
                    created(a, b);
            else if (sort === 'due_date_asc' || sort === 'due_date_desc')
                result =
                    due(a, b, sort === 'due_date_desc' ? -1 : 1) ||
                    priority(a, b, -1) ||
                    title(a, b);
            else if (sort === 'priority_asc' || sort === 'priority_desc')
                result =
                    priority(a, b, sort === 'priority_desc' ? -1 : 1) ||
                    due(a, b) ||
                    title(a, b);
            else
                result =
                    (sort === 'oldest' ? -created(a, b) : created(a, b)) ||
                    title(a, b);
            return result || a.id - b.id;
        });
}
