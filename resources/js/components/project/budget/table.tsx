import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { Input } from '@/components/ui/input';
import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import BudgetTableContent from './table-content';
import type { BudgetDTO, BudgetPageProps } from '@/types/project/budget';
import {
    bulkDestroy,
    destroy,
} from '@/actions/App/Http/Controllers/BudgetController';
import { selectBudgetIds, reconcileBudgetSelection } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';
import type { useBudgetExpenses } from '@/hooks/use-budget-expenses';

export type BudgetExpenseState = ReturnType<typeof useBudgetExpenses>;
type Props = {
    budgets: BudgetDTO[];
    selectionKey: string;
    pending: boolean;
    onPendingChange: (pending: boolean) => void;
    expenseState: BudgetExpenseState;
};

export default function BudgetTable({
    budgets,
    selectionKey,
    pending,
    onPendingChange,
    expenseState,
}: Props) {
    const { weddingId } = usePage<BudgetPageProps>().props;
    const expectedCycle = usePlanningCycleVersion();
    const [selection, setSelection] = useState<{ key: string; ids: string[] }>({
        key: selectionKey,
        ids: [],
    });
    const [message, setMessage] = useState('');
    const pendingRef = useRef(false);
    const checkbox = useRef<HTMLInputElement>(null);
    const eligible = budgets
        .filter((row) => row.permissions.delete)
        .map((row) => row.id);
    const currentSelection = reconcileBudgetSelection(
        selection,
        selectionKey,
        eligible,
    );
    if (currentSelection !== selection) setSelection(currentSelection);
    const selectedIds = currentSelection.ids;
    const allChecked =
        eligible.length > 0 && eligible.every((id) => selectedIds.includes(id));
    useEffect(() => {
        if (checkbox.current)
            checkbox.current.indeterminate =
                selectedIds.length > 0 && !allChecked;
    }, [selectedIds.length, allChecked]);
    const choose = (targets: string[]) => {
        if (pending || pendingRef.current) return;
        const result = selectBudgetIds(selectedIds, targets);
        setMessage(
            result.error
                ? 'Maksimal 50 Budget per operasi. Pilihan tidak diubah.'
                : '',
        );
        setSelection({ key: selectionKey, ids: result.ids });
    };
    const toggleSelect = (id: string) =>
        choose(
            selectedIds.includes(id)
                ? selectedIds.filter((value) => value !== id)
                : [...selectedIds, id],
        );
    const handleSelectAll = (checked: boolean) =>
        choose(checked ? eligible : []);
    const remove = (ids: string[], bulk: boolean) => {
        if (
            pending ||
            pendingRef.current ||
            !ids.length ||
            ids.some((id) => !eligible.includes(id))
        )
            return;
        const snapshot = [...ids];
        if (
            !window.confirm(
                `Hapus ${snapshot.length} Budget beserta seluruh pengeluarannya?`,
            )
        )
            return;
        pendingRef.current = true;
        onPendingChange(true);
        setMessage('');
        router.delete(
            bulk
                ? withStringRouteIds(bulkDestroy.url)({ wedding: weddingId })
                : withStringRouteIds(destroy.url)({ wedding: weddingId, budget: snapshot[0] }),
            {
                data: bulk
                    ? { expected_cycle: expectedCycle, budget_ids: snapshot }
                    : { expected_cycle: expectedCycle },
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => setSelection({ key: selectionKey, ids: [] }),
                onError: (errors) =>
                    setMessage(Object.values(errors).join(' ')),
                onFinish: () => {
                    pendingRef.current = false;
                    onPendingChange(false);
                },
            },
        );
    };
    const handleBulkDelete = () => remove(selectedIds, true);
    return (
        <>
            <p
                role="status"
                aria-live="polite"
                className="text-destructive text-sm"
            >
                {message}
            </p>
            {/* Toolbar */}
            <div
                className={`fixed inset-x-0 -bottom-2 z-50 flex justify-center transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}
            >
                {/* Selected Item Delete Button (Bulk Delete Button) */}
                <div
                    className={`bg-primary border-border flex w-auto items-center justify-center gap-3 rounded-md border-2 p-2 ${selectedIds.length > 0 ? '' : 'invisible'}`}
                >
                    {/* Delete Budget - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={handleBulkDelete}
                        disabled={pending}
                    >
                        <div>
                            <i className="fa-solid fa-trash mr-2"></i>
                            Delete {selectedIds.length} item
                        </div>
                    </Button>
                    {/* Select All Budget - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => handleSelectAll(!allChecked)}
                        disabled={pending}
                    >
                        {allChecked ? (
                            <div>
                                <i className="fa-solid fa-square mr-2"></i>
                                Deselect All
                            </div>
                        ) : (
                            <div>
                                <i className="fa-solid fa-square-check mr-2"></i>
                                Select All
                            </div>
                        )}
                    </Button>
                </div>
            </div>
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    {/* Main Table */}
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        {/* Header Tabel */}
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                <th className="w-15 px-5 py-3.5 font-semibold">
                                    <Input
                                        type="checkbox"
                                        className="accent-primary h-4 max-w-4 cursor-pointer"
                                        ref={checkbox}
                                        checked={allChecked}
                                        aria-label="Pilih semua Budget"
                                        disabled={
                                            pending || eligible.length === 0
                                        }
                                        onChange={(e) =>
                                            handleSelectAll(e.target.checked)
                                        }
                                    />
                                </th>

                                {/* Bungkus teks dengan <div> yang memiliki resize-x */}
                                <th className="p-0 font-semibold">
                                    <div className="w-50 min-w-50 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Budget Name
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-45 max-w-55 min-w-45 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Category
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-45 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Estimation Amount
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-45 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Total Paid
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-45 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Sisa Anggaran
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-45 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Notes
                                    </div>
                                </th>
                                <th className="p-0 font-semibold">
                                    <div className="w-70 min-w-70 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Action
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-border divide-x divide-y">
                            <BudgetTableContent
                                budgets={budgets}
                                selectedIds={selectedIds}
                                toggleSelect={toggleSelect}
                                pending={pending}
                                onPendingChange={onPendingChange}
                                handleDelete={(id) => remove([id], false)}
                                expenseState={expenseState}
                            />
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
