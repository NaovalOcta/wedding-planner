import { Head, setLayoutProps } from '@inertiajs/react';
import FinancialSummary from '@/components/project/budget/financial-summary';
import BudgetTable from '@/components/project/budget/table';
import { show as weddingShow } from '@/routes/weddings';
import { index } from '@/routes/weddings/budgets';
import type { BudgetIndexPageProps } from '@/types/project/budget';
import BudgetForm from '@/components/project/budget/budget-form';
import CategoryManager from '@/components/project/budget/category-manager';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';

export default function BudgetIndex({
    wedding,
    weddingId,
    budgets,
    summary,
    availableCategories,
    permissions,
}: BudgetIndexPageProps) {
    const drawer = useDrawerForm();
    setLayoutProps({
        breadcrumbs: [
            { title: wedding.wedding_name, href: weddingShow(wedding.id) },
            { title: 'Budget Management', href: index(weddingId) },
        ],
    });
    return (
        <>
            <Head title="Budget Management" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">
                            Budget Management
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Kelola estimasi dan pengeluaran{' '}
                            {wedding.wedding_name}.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        {permissions.create_custom_category && (
                            <Button
                                variant="outline"
                                onClick={() => {
                                    const pendingRef = { current: false };
                                    drawer.open({
                                        title: 'Kelola Kategori',
                                        canDismiss: () => !pendingRef.current,
                                        render: (controls) => (
                                            <CategoryManager
                                                {...controls}
                                                pendingRef={pendingRef}
                                                weddingId={weddingId}
                                                availableCategories={
                                                    availableCategories
                                                }
                                            />
                                        ),
                                    });
                                }}
                            >
                                Kelola Kategori
                            </Button>
                        )}
                        {permissions.create_budget && (
                            <Button
                                onClick={() => {
                                    const pendingRef = { current: false };
                                    drawer.open({
                                        title: 'Tambah Budget',
                                        canDismiss: () => !pendingRef.current,
                                        render: (controls) => (
                                            <BudgetForm
                                                {...controls}
                                                pendingRef={pendingRef}
                                                weddingId={weddingId}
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
                                Tambah Budget
                            </Button>
                        )}
                    </div>
                </header>
                <FinancialSummary
                    estimated={summary.total_estimated_budget}
                    expense={summary.total_expense}
                    remaining={summary.remaining_budget}
                    overBudget={summary.is_over_budget}
                    currency={summary.currency}
                />
                <BudgetTable
                    weddingId={weddingId}
                    budgets={budgets}
                    availableCategories={availableCategories}
                    canCreateCustomCategory={permissions.create_custom_category}
                />
            </div>
        </>
    );
}
