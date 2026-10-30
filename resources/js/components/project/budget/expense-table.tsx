import { formatExpenseDate, formatIdr } from '@/lib/budget-management';
import type { ExpenseDto } from '@/types/project/budget';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { Button } from '@/components/ui/button';
import DeleteButton from '@/components/project/checklist/delete-button';
import ExpensesForm from './expenses-form';
import { destroy } from '@/routes/weddings/budgets/expenses';

export default function ExpenseTable({
    expenses,
    weddingId,
    budgetId,
}: {
    expenses: ExpenseDto[];
    weddingId: number;
    budgetId: number;
}) {
    const drawer = useDrawerForm();
    return (
        <div className="bg-card overflow-x-auto rounded-md border">
            <table className="w-full text-left text-sm">
                <thead className="bg-muted/50">
                    <tr>
                        {[
                            'Deskripsi',
                            'Vendor',
                            'Tanggal',
                            'Nominal',
                            'Catatan',
                            'Aksi',
                        ].map((label) => (
                            <th key={label} scope="col" className="px-5 py-4">
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {expenses.length === 0 ? (
                        <tr>
                            <td
                                colSpan={6}
                                className="text-muted-foreground p-8 text-center"
                            >
                                Belum ada pengeluaran.
                            </td>
                        </tr>
                    ) : (
                        expenses.map((expense) => (
                            <tr
                                key={expense.id}
                                className="border-t [&>td]:px-5 [&>td]:py-4"
                            >
                                <td>{expense.description}</td>
                                <td>{expense.vendor_name ?? '—'}</td>
                                <td className="whitespace-nowrap">
                                    {formatExpenseDate(expense.expense_date)}
                                </td>
                                <td className="whitespace-nowrap">
                                    {formatIdr(expense.amount)}
                                </td>
                                <td className="max-w-72 wrap-anywhere whitespace-pre-wrap">
                                    {expense.notes ?? '—'}
                                </td>
                                <td>
                                    <div className="flex gap-3">
                                        {expense.permissions.update && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => {
                                                    const pendingRef = {
                                                        current: false,
                                                    };
                                                    drawer.open({
                                                        title: 'Edit Pengeluaran',
                                                        canDismiss: () =>
                                                            !pendingRef.current,
                                                        render: (controls) => (
                                                            <ExpensesForm
                                                                {...controls}
                                                                pendingRef={
                                                                    pendingRef
                                                                }
                                                                weddingId={
                                                                    weddingId
                                                                }
                                                                budgetId={
                                                                    budgetId
                                                                }
                                                                expense={
                                                                    expense
                                                                }
                                                            />
                                                        ),
                                                    });
                                                }}
                                            >
                                                Edit {expense.description}
                                            </Button>
                                        )}
                                        {expense.permissions.delete && (
                                            <DeleteButton
                                                action={destroy({
                                                    wedding: weddingId,
                                                    budget: budgetId,
                                                    expense: expense.id,
                                                })}
                                                confirmation={`Hapus pengeluaran “${expense.description}”?`}
                                                label={`Hapus pengeluaran ${expense.description}`}
                                            />
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
