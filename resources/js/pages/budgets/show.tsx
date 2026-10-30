import { Head, Link, setLayoutProps } from '@inertiajs/react';
import ExpenseTable from '@/components/project/budget/expense-table';
import FinancialSummary from '@/components/project/budget/financial-summary';
import { show as weddingShow } from '@/routes/weddings';
import { index, show } from '@/routes/weddings/budgets';
import type { BudgetShowPageProps } from '@/types/project/budget';
import BudgetForm from '@/components/project/budget/budget-form';
import ExpensesForm from '@/components/project/budget/expenses-form';
import DeleteButton from '@/components/project/checklist/delete-button';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { destroy } from '@/routes/weddings/budgets';

export default function BudgetShow({
    wedding,
    weddingId,
    budget,
    expenses,
    availableCategories,
    permissions,
}: BudgetShowPageProps) {
    const drawer = useDrawerForm();
    setLayoutProps({
        breadcrumbs: [
            { title: wedding.wedding_name, href: weddingShow(wedding.id) },
            { title: 'Budget Management', href: index(weddingId) },
            {
                title: budget.name,
                href: show({ wedding: weddingId, budget: budget.id }),
            },
        ],
    });
    return (
        <>
            <Head title={budget.name} />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <Link href={index(weddingId)} className="text-primary text-sm">
                    ← Semua Budget
                </Link>
                <header className="space-y-3">
                    <h1 className="text-2xl font-bold wrap-anywhere">
                        {budget.name}
                    </h1>
                    <p className="text-muted-foreground text-sm">
                        {budget.budget_category.name}
                    </p>
                    <p className="wrap-anywhere whitespace-pre-wrap">
                        {budget.notes}
                    </p>
                    <div className="flex flex-wrap gap-3">
                        {budget.permissions.update && (
                            <Button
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
                                                    permissions.create_custom_category
                                                }
                                            />
                                        ),
                                    });
                                }}
                            >
                                Edit Budget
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
                </header>
                <FinancialSummary
                    estimated={budget.estimated_amount}
                    expense={budget.total_expense}
                    remaining={budget.remaining_budget}
                    overBudget={budget.is_over_budget}
                    currency={budget.currency}
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold">Pengeluaran</h2>
                    {permissions.create_expense && (
                        <Button
                            onClick={() => {
                                const pendingRef = { current: false };
                                drawer.open({
                                    title: 'Tambah Pengeluaran',
                                    canDismiss: () => !pendingRef.current,
                                    render: (controls) => (
                                        <ExpensesForm
                                            {...controls}
                                            pendingRef={pendingRef}
                                            weddingId={weddingId}
                                            budgetId={budget.id}
                                        />
                                    ),
                                });
                            }}
                        >
                            Tambah Pengeluaran
                        </Button>
                    )}
                </div>
                <ExpenseTable
                    expenses={expenses}
                    weddingId={weddingId}
                    budgetId={budget.id}
                />
            </div>
        </>
    );
}
