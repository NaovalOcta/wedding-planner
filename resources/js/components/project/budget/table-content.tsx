import { Link } from '@inertiajs/react';
import { formatIdr } from '@/lib/budget-management';
import { show } from '@/routes/weddings/budgets';
import type { BudgetDto } from '@/types/project/budget';
import type { BudgetCategoryDto } from '@/types/project/budget';
import BudgetForm from './budget-form';
import DeleteButton from '@/components/project/checklist/delete-button';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { destroy } from '@/routes/weddings/budgets';

export default function BudgetTableContent({
    weddingId,
    budgets,
    availableCategories,
    canCreateCustomCategory,
}: {
    weddingId: number;
    budgets: BudgetDto[];
    availableCategories: BudgetCategoryDto[];
    canCreateCustomCategory: boolean;
}) {
    const drawer = useDrawerForm();
    return budgets.length === 0 ? (
        <tr>
            <td colSpan={7} className="text-muted-foreground p-8 text-center">
                Belum ada Budget.
            </td>
        </tr>
    ) : (
        budgets.map((budget) => (
            <tr
                key={budget.id}
                className="border-border border-t [&>td]:px-5 [&>td]:py-4"
            >
                <td>
                    <Link
                        className="text-primary font-medium underline-offset-4 hover:underline"
                        href={show({ wedding: weddingId, budget: budget.id })}
                    >
                        {budget.name}
                    </Link>
                </td>
                <td>{budget.budget_category.name}</td>
                <td className="whitespace-nowrap">
                    {formatIdr(budget.estimated_amount)}
                </td>
                <td className="whitespace-nowrap">
                    {formatIdr(budget.total_expense)}
                </td>
                <td
                    className={
                        budget.is_over_budget
                            ? 'text-destructive whitespace-nowrap'
                            : 'whitespace-nowrap'
                    }
                >
                    {formatIdr(budget.remaining_budget)}
                </td>
                <td className="max-w-72 wrap-anywhere whitespace-pre-wrap">
                    {budget.notes ?? '—'}
                </td>
                <td>
                    <div className="flex flex-wrap items-center gap-3">
                        <Link
                            href={show({
                                wedding: weddingId,
                                budget: budget.id,
                            })}
                        >
                            Lihat pengeluaran ({budget.expenses_count})
                        </Link>
                        {budget.permissions.update && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    const pendingRef = { current: false };
                                    drawer.open({
                                        title: 'Edit Budget',
                                        canDismiss: () => !pendingRef.current,
                                        render: (controls) => (
                                            <BudgetForm
                                                {...controls}
                                                pendingRef={pendingRef}
                                                weddingId={weddingId}
                                                budget={budget}
                                                availableCategories={
                                                    availableCategories
                                                }
                                                canCreateCustomCategory={
                                                    canCreateCustomCategory
                                                }
                                            />
                                        ),
                                    });
                                }}
                            >
                                Edit {budget.name}
                            </Button>
                        )}
                        {budget.permissions.delete && (
                            <DeleteButton
                                action={destroy({
                                    wedding: weddingId,
                                    budget: budget.id,
                                })}
                                label={`Hapus Budget ${budget.name}`}
                                confirmation={`Hapus Budget “${budget.name}” beserta seluruh Expense yang masih terkait saat penghapusan? BudgetCategory dan WeddingVendor tetap tersimpan.`}
                            />
                        )}
                    </div>
                </td>
            </tr>
        ))
    );
}
