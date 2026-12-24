import { Button } from '@/components/ui/button';
import {
    BudgetTableContentProps,
    SingleBudgetTableContentProps,
} from '@/types/project/table-content';
import { DollarSign, PenBoxIcon, Trash2Icon } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import BudgetForm from '@/components/project/budget/budget-form';
import { BudgetDTO } from '@/types/project/budget';
import DropdownExpense from './dropdown-expense';
import { Fragment } from 'react';
import { usePage } from '@inertiajs/react';
import { formatMoney } from '@/lib/budget';
import type { BudgetPageProps } from '@/types/project/budget';
import type { BudgetExpenseState } from './table';

export default function BudgetTableContent({
    budgets,
    selectedIds,
    toggleSelect,
    pending,
    onPendingChange,
    handleDelete,
    expenseState,
}: BudgetTableContentProps & {
    pending: boolean;
    onPendingChange: (value: boolean) => void;
    handleDelete: (id: string) => void;
    expenseState: BudgetExpenseState;
}) {
    const { weddingId } = usePage<BudgetPageProps>().props;
    const { open } = useDrawerForm();
    const { expandedIds: expandedBudgetIds, toggle: togglePayment } =
        expenseState;

    // Handle Edit Budget Form with Drawer
    const handleEditBudgetForm = (budget: BudgetDTO): void => {
        if (!budget.permissions.update || pending) return;
        open<BudgetDTO>({
            guarded: true,
            scopeKey: weddingId,
            title: budget.name,
            description:
                'Silahkan isi dan ubah data dibawah ini untuk mengubah data Budget',
            render: (controls) => <BudgetForm {...controls} budget={budget} />,
        });
    };

    // Used to render budget table content
    const tableBudgetContent = ({
        budget,
        selectedIds,
        toggleSelect,
    }: SingleBudgetTableContentProps) => {
        return (
            <Fragment key={`budget.${budget.id}`}>
                {/* Row Budget */}
                <tr
                    className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors`}
                >
                    <td className="w-15 px-5 py-3.5 font-semibold">
                        <Input
                            type="checkbox"
                            className="accent-primary h-4 max-w-4 cursor-pointer"
                            checked={selectedIds.includes(budget.id)}
                            disabled={pending || !budget.permissions.delete}
                            aria-label={`Pilih ${budget.name}`}
                            onChange={() => toggleSelect(budget.id)}
                        />
                    </td>
                    {/* Name */}
                    <td
                        className="hover:text-accent max-w-45 cursor-pointer truncate px-5 py-4 font-semibold whitespace-nowrap"
                        title={'Edit ' + budget.name}
                        onClick={() => handleEditBudgetForm(budget)}
                    >
                        <div className="flex flex-row items-center justify-between gap-5 truncate">
                            {budget.name}
                        </div>
                    </td>
                    {/* Category */}
                    <td className="max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        <div
                            className={`bg-accent border-border flex items-center justify-center gap-2 rounded-sm border py-0.5 text-white capitalize shadow-sm`}
                        >
                            {budget.budget_category.name || '━'}
                        </div>
                    </td>
                    {/* Estimated Amount */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={formatMoney(budget.estimated_amount)}
                    >
                        {formatMoney(budget.estimated_amount)}
                    </td>
                    {/* Total Paid */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={formatMoney(budget.total_paid_amount)}
                    >
                        {formatMoney(budget.total_paid_amount)}
                    </td>
                    {/* Remaining Amount */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={formatMoney(budget.remaining_budget)}
                    >
                        {formatMoney(budget.remaining_budget)}
                    </td>
                    {/* Notes */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={budget.notes || ''}
                    >
                        {budget.notes || '━'}
                    </td>
                    <td className="max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        <div className="space-x-2">
                            {/* Edit Budget Button */}
                            <Button
                                variant="outline"
                                size="sm"
                                className="text-muted-foreground cursor-pointer hover:text-orange-500"
                                onClick={() => handleEditBudgetForm(budget)}
                                title="edit Budget"
                                disabled={pending || !budget.permissions.update}
                            >
                                <PenBoxIcon />
                            </Button>
                            {/* Delete Budget Button */}
                            <Button
                                variant="outline"
                                size="sm"
                                className="hover:text-destructive text-muted-foreground cursor-pointer"
                                onClick={() => handleDelete(budget.id)}
                                title="Hapus Budget"
                                disabled={pending || !budget.permissions.delete}
                            >
                                <Trash2Icon />
                            </Button>
                            {/* Expenses Payment Button */}
                            <Button
                                variant="outline"
                                size="sm"
                                className={`cursor-pointer transition-colors ${
                                    expandedBudgetIds.includes(budget.id)
                                        ? 'border-primary text-primary bg-primary/5'
                                        : 'text-muted-foreground hover:text-accent'
                                }`}
                                onClick={() => togglePayment(budget.id)}
                                title="Lihat Pembayaran"
                                disabled={pending}
                            >
                                <div className="flex items-center">
                                    <DollarSign className="size-4" />
                                    <span className="ml-1.5 font-medium">
                                        Pembayaran
                                    </span>
                                    <i
                                        className={`fa-solid fa-angle-right ml-2 text-xs transition-transform duration-200 ${
                                            expandedBudgetIds.includes(
                                                budget.id,
                                            )
                                                ? 'rotate-90'
                                                : ''
                                        }`}
                                    />
                                </div>
                            </Button>
                        </div>
                    </td>
                </tr>
                <DropdownExpense
                    budget={budget}
                    entry={expenseState.entries[budget.id]}
                    retry={() => expenseState.retry(budget.id)}
                    pending={pending}
                    onPendingChange={onPendingChange}
                    isExpanded={expandedBudgetIds.includes(budget.id)}
                />
            </Fragment>
        );
    };

    return (
        <>
            {budgets.length > 0 ? (
                budgets.map((budget) => {
                    return tableBudgetContent({
                        budget,
                        selectedIds,
                        toggleSelect,
                    });
                })
            ) : (
                <tr>
                    <td
                        colSpan={8}
                        className="text-muted-foreground px-5 py-8 text-center"
                    >
                        Tidak ada data Budget.
                    </td>
                </tr>
            )}
        </>
    );
}
