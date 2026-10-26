import { useState } from 'react';
import BulkDeleteToolbar from '../bulk-delete-toolbar';
import { bulkDestroy } from '@/routes/weddings/tasks';
import TableContent from './table-content';
import type { ChecklistChoice, TaskItem } from '@/types/project/checklist-task';

type Props = {
    tasks: TaskItem[];
    checklists: ChecklistChoice[];
    weddingId: number;
    canBulkDelete?: boolean;
};
export default function TaskTable({
    tasks,
    checklists,
    weddingId,
    canBulkDelete = false,
}: Props) {
    const [selection, setSelection] = useState<number[]>([]);
    const eligible = tasks
        .filter((task) => task.permissions?.delete)
        .map((task) => task.id);
    const selectedIds = selection.filter((id) => eligible.includes(id));
    const toggleSelect = (id: number) =>
        setSelection(
            selectedIds.includes(id)
                ? selectedIds.filter((value) => value !== id)
                : selectedIds.length < 100
                  ? [...selectedIds, id]
                  : selectedIds,
        );
    return (
        <div className="space-y-3">
            {canBulkDelete && (
                <BulkDeleteToolbar
                    ids={selectedIds}
                    action={bulkDestroy(weddingId)}
                    resource="Task"
                    onDeleted={() => setSelection([])}
                />
            )}
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        <caption className="sr-only">Daftar Task</caption>
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                {canBulkDelete && (
                                    <th className="px-5 py-3.5">
                                        <input
                                            type="checkbox"
                                            aria-label="Pilih semua Task (maksimal 100)"
                                            checked={
                                                eligible.length > 0 &&
                                                selectedIds.length ===
                                                    Math.min(
                                                        eligible.length,
                                                        100,
                                                    )
                                            }
                                            onChange={(e) =>
                                                setSelection(
                                                    e.target.checked
                                                        ? eligible.slice(0, 100)
                                                        : [],
                                                )
                                            }
                                        />
                                    </th>
                                )}
                                {[
                                    'Title',
                                    'Description',
                                    'Checklist',
                                    'Status',
                                    'Priority',
                                    'Created Date',
                                    'Due Date',
                                    'Completed Date',
                                    'Actions',
                                ].map((label) => (
                                    <th
                                        key={label}
                                        scope="col"
                                        className="px-5 py-3.5 font-semibold"
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-border divide-y">
                            <TableContent
                                tasks={tasks}
                                checklists={checklists}
                                weddingId={weddingId}
                                canSelect={canBulkDelete}
                                selectedIds={selectedIds}
                                toggleSelect={toggleSelect}
                            />
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
