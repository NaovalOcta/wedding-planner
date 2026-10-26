import { useState } from 'react';
import BulkDeleteToolbar from './bulk-delete-toolbar';
import { bulkDestroy } from '@/routes/weddings/checklists';
import TableContent from './table-content';
import type { ChecklistItem } from '@/types/project/checklist';

type Props = {
    checklists: ChecklistItem[];
    weddingId: number;
    canBulkDelete?: boolean;
};
export default function ChecklistTable({
    checklists,
    weddingId,
    canBulkDelete = false,
}: Props) {
    const [selection, setSelection] = useState<number[]>([]);
    const eligible = checklists
        .filter((checklist) => checklist.permissions?.delete)
        .map((checklist) => checklist.id);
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
                    resource="Checklist"
                    onDeleted={() => setSelection([])}
                />
            )}
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        <caption className="sr-only">Daftar Checklist</caption>
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                {canBulkDelete && (
                                    <th className="px-5 py-3.5">
                                        <input
                                            type="checkbox"
                                            aria-label="Pilih semua Checklist (maksimal 100)"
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
                                    'Progress',
                                    'Created Date',
                                    'Updated Date',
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
