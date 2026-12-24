import { Pencil, Trash2 } from 'lucide-react';
import { formatWibDateTime } from '@/lib/event-datetime';
import type { RundownWire } from '@/types/events';

type RundownTableProps = {
    rundown: {
        scheduled: RundownWire[];
        unscheduled: RundownWire[];
    };
    deleted?: boolean;
    onEdit?: (item: RundownWire) => void;
    onDelete?: (item: RundownWire) => void;
};

function Group({
    title,
    items,
    empty,
    onEdit,
    onDelete,
}: {
    title: string;
    items: RundownWire[];
    empty: string;
    onEdit?: (item: RundownWire) => void;
    onDelete?: (item: RundownWire) => void;
}) {
    return (
        <section aria-label={title} className="space-y-2">
            <h3 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                {title}
            </h3>
            {items.length === 0 ? (
                <p className="border-border text-muted-foreground rounded-lg border border-dashed p-4 text-sm">
                    {empty}
                </p>
            ) : (
                <ol className="divide-border border-border divide-y overflow-hidden rounded-xl border">
                    {items.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-col gap-1 p-4 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="min-w-0">
                                <p className="text-foreground font-medium">
                                    {item.activity_name}
                                </p>
                                {item.description ? (
                                    <p className="text-muted-foreground mt-0.5 line-clamp-2 text-sm">
                                        {item.description}
                                    </p>
                                ) : null}
                            </div>
                            <div className="text-muted-foreground flex shrink-0 items-center gap-3 text-sm tabular-nums">
                                {item.start_at ? (
                                    <span>
                                        {formatWibDateTime(item.start_at)} –{' '}
                                        {item.end_at
                                            ? formatWibDateTime(item.end_at)
                                            : ''}{' '}
                                        WIB
                                    </span>
                                ) : (
                                    <span>Belum dijadwalkan</span>
                                )}
                                {onEdit && item.permissions.update ? (
                                    <button
                                        type="button"
                                        aria-label="Edit item"
                                        title="Edit item"
                                        onClick={() => onEdit(item)}
                                        className="text-muted-foreground hover:bg-muted/50 hover:text-foreground rounded-md p-1.5"
                                    >
                                        <Pencil
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                ) : null}
                                {onDelete && item.permissions.delete ? (
                                    <button
                                        type="button"
                                        aria-label="Delete item"
                                        title="Delete item"
                                        onClick={() => onDelete(item)}
                                        className="text-muted-foreground hover:bg-destructive/10 hover:text-destructive rounded-md p-1.5"
                                    >
                                        <Trash2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </button>
                                ) : null}
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

/** Grouped rundown rendering straight from server props; no client regrouping. */
export function RundownTable({
    rundown,
    deleted = false,
    onEdit,
    onDelete,
}: RundownTableProps) {
    const edit = deleted ? undefined : onEdit;
    const remove = deleted ? undefined : onDelete;

    return (
        <div className="space-y-6">
            <Group
                title="Dijadwalkan"
                items={rundown.scheduled}
                empty="Belum ada item rundown yang dijadwalkan."
                onEdit={edit}
                onDelete={remove}
            />
            <Group
                title="Belum dijadwalkan"
                items={rundown.unscheduled}
                empty="Tidak ada item rundown tanpa jadwal."
                onEdit={edit}
                onDelete={remove}
            />
            {deleted ? (
                <p className="text-muted-foreground text-xs">
                    Rundown event terhapus bersifat hanya-baca.
                </p>
            ) : null}
        </div>
    );
}
