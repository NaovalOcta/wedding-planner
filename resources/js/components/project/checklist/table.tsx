import BulkDeleteToolbar from './bulk-delete-toolbar';
import TableContent from './table-content';
import { bulkDestroy } from '@/routes/weddings/checklists';
import { bulkDestroy as bulkDestroyTasks } from '@/routes/weddings/tasks';
import { useState } from 'react';
import type { ChecklistItem } from '@/types/project/checklist';
import type {
    ChecklistChoice,
    ResourceSelection,
} from '@/types/project/checklist-task';

type Props = {
    checklists: ChecklistItem[];
    choices: ChecklistChoice[];
    weddingId: number;
    canBulkDelete?: boolean;
    selection: ResourceSelection;
    setSelection: (selection: ResourceSelection) => void;
};

export default function ChecklistTable({
    checklists,
    choices,
    weddingId,
    canBulkDelete = false,
    selection,
    setSelection,
}: Props) {
    const [eligibleTasks, setEligibleTasks] = useState<number[]>([]);
    const [refreshRevision, setRefreshRevision] = useState(0);
    const eligibleChecklists = checklists
        .filter((item) => item.permissions?.delete)
        .map((item) => item.id);
    const eligible =
        selection.resource === 'Checklist' ? eligibleChecklists : eligibleTasks;
    const selectedIds = selection.ids;
    const allSelected =
        eligible.length > 0 && eligible.every((id) => selectedIds.includes(id));
    const toggleAll = () => {
        if (allSelected) setSelection({ ...selection, ids: [] });
        else if (eligible.length > 100)
            window.alert('Maksimal 100 Checklist dapat dipilih sekaligus.');
        else setSelection({ ...selection, ids: eligible });
    };
    const toggleSelect = (
        resource: ResourceSelection['resource'],
        id: number,
    ) => {
        if (
            selection.resource !== resource &&
            selectedIds.length &&
            !window.confirm(
                'Mengganti jenis pilihan akan menghapus pilihan saat ini. Lanjutkan?',
            )
        )
            return;
        const ids = selection.resource === resource ? selectedIds : [];
        if (ids.includes(id))
            setSelection({
                resource,
                ids: ids.filter((value) => value !== id),
            });
        else if (ids.length < 100)
            setSelection({ resource, ids: [...ids, id] });
        else window.alert('Maksimal 100 item dapat dipilih sekaligus.');
    };
    const columns = [
        ['Title', 'min-w-85 w-85'],
        ['Description', 'min-w-35 w-50'],
        ['Status', 'min-w-35 w-35'],
        ['Priority', 'min-w-30 w-30'],
        ['Created Date', 'min-w-40 w-40'],
        ['Due Date', 'min-w-40 w-40'],
        ['Completed Date', 'min-w-40 w-40'],
    ];
    return (
        <>
            {canBulkDelete && (
                <BulkDeleteToolbar
                    ids={selectedIds}
                    action={
                        selection.resource === 'Checklist'
                            ? bulkDestroy(weddingId)
                            : bulkDestroyTasks(weddingId)
                    }
                    resource={selection.resource}
                    onDeleted={() => {
                        setSelection({ resource: 'Checklist', ids: [] });
                        setRefreshRevision((value) => value + 1);
                    }}
                    floating
                    onSelectAll={toggleAll}
                    allSelected={allSelected}
                />
            )}
            <div className="border-border bg-card w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        <caption className="sr-only">Daftar Checklist</caption>
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                <th className="w-15 px-5 py-3.5 font-semibold">
                                    {canBulkDelete && (
                                        <input
                                            type="checkbox"
                                            aria-label="Pilih semua Checklist"
                                            checked={
                                                selection.resource ===
                                                    'Checklist' && allSelected
                                            }
                                            onChange={() => {
                                                if (
                                                    selection.resource ===
                                                        'Task' &&
                                                    selectedIds.length &&
                                                    !window.confirm(
                                                        'Mengganti jenis pilihan akan menghapus pilihan saat ini. Lanjutkan?',
                                                    )
                                                )
                                                    return;
                                                if (
                                                    eligibleChecklists.length >
                                                    100
                                                )
                                                    window.alert(
                                                        'Maksimal 100 Checklist dapat dipilih sekaligus.',
                                                    );
                                                else
                                                    setSelection({
                                                        resource: 'Checklist',
                                                        ids:
                                                            selection.resource ===
                                                                'Checklist' &&
                                                            allSelected
                                                                ? []
                                                                : eligibleChecklists,
                                                    });
                                            }}
                                            className="accent-primary h-4 w-4 cursor-pointer"
                                        />
                                    )}
                                </th>
                                {columns.map(([label, width]) => (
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
                        <tbody className="divide-border divide-x divide-y">
                            <TableContent
                                checklists={checklists}
                                choices={choices}
                                weddingId={weddingId}
                                canSelect={canBulkDelete}
                                selection={selection}
                                toggleSelect={toggleSelect}
                                onTasksAvailable={setEligibleTasks}
                                refreshRevision={refreshRevision}
                            />
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
