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
