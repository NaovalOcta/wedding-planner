import BulkDeleteToolbar from '../bulk-delete-toolbar';
import { bulkDestroy } from '@/routes/weddings/tasks';
import TableContent from './table-content';
import type { ChecklistChoice, TaskItem } from '@/types/project/checklist-task';

type Props = {
    tasks: TaskItem[];
    checklists: ChecklistChoice[];
    weddingId: number;
    canBulkDelete?: boolean;
    selection?: number[];
    setSelection?: (ids: number[]) => void;
};
export default function TaskTable({
    tasks,
    checklists,
    weddingId,
    canBulkDelete = false,
    selection: externalSelection,
    setSelection: setExternalSelection,
}: Props) {
    const [localSelection, setLocalSelection] = useState<number[]>([]);
    const selection = externalSelection ?? localSelection;
    const setSelection = setExternalSelection ?? setLocalSelection;
    const eligible = tasks
        .filter((task) => task.permissions?.delete)
        .map((task) => task.id);
    const selectedIds = selection.filter((id) => eligible.includes(id));
    const allSelected =
        eligible.length > 0 && eligible.every((id) => selectedIds.includes(id));
    const toggleAll = () => {
        if (allSelected) setSelection([]);
        else if (eligible.length > 100)
            window.alert('Maksimal 100 Task dapat dipilih sekaligus.');
        else setSelection(eligible);
    };
    const toggleSelect = (id: number) => {
        if (selectedIds.includes(id))
            setSelection(selectedIds.filter((value) => value !== id));
        else if (selectedIds.length < 100) setSelection([...selectedIds, id]);
        else window.alert('Maksimal 100 Task dapat dipilih sekaligus.');
    };
    return (
        <div className="space-y-3">
            {canBulkDelete && (
                <BulkDeleteToolbar
                    ids={selectedIds}
                    action={bulkDestroy(weddingId)}
                    resource="Task"
                    onDeleted={() => setSelection([])}
                    floating
                    onSelectAll={toggleAll}
                    allSelected={allSelected}
                />
            )}
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        <caption className="sr-only">Daftar Task</caption>
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                <th className="px-5 py-3.5">
                                    {canBulkDelete && (
                                        <input
                                            type="checkbox"
                                            aria-label="Pilih semua Task (maksimal 100)"
                                            checked={allSelected}
                                            onChange={toggleAll}
                                        />
                                    )}
                                </th>
                                {[
                                    ['Title', 'min-w-85 w-85'],
                                    ['Description', 'min-w-35 w-50'],
                                    ['Status', 'min-w-35 w-35'],
                                    ['Priority', 'min-w-30 w-30'],
                                    ['Created Date', 'min-w-40 w-40'],
                                    ['Due Date', 'min-w-40 w-40'],
                                    ['Completed Date', 'min-w-40 w-40'],
                                ].map(([label, width]) => (
                                    <th
                                        key={label}
                                        scope="col"
                                        className="p-0 font-semibold"
                                    >
                                        <div
                                            className={`resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden ${width}`}
                                        >
                                            {label}
                                        </div>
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
import { useState } from 'react';
