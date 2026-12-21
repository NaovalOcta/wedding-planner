import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { Button } from '@/components/ui/button';
import type {
    BudgetDTO,
    ExpenseDTO,
    BudgetPageProps,
} from '@/types/project/budget';
import { Plus, PenBoxIcon, Trash2Icon, Wallet, Receipt } from 'lucide-react';
import ExpensesForm from '@/components/project/budget/expenses-form';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { destroy } from '@/actions/App/Http/Controllers/ExpenseController';
import { displayDate, expenseModeLabel, formatMoney } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';
import type { ExpenseEntry } from '@/hooks/use-budget-expenses';

interface DropdownExpenseProps {
    budget: BudgetDTO;
    isExpanded: boolean;
    entry?: ExpenseEntry;
    retry: () => void;
    pending: boolean;
    onPendingChange: (value: boolean) => void;
}

export default function DropdownExpense({
    budget,
    isExpanded,
    entry,
    retry,
    pending,
    onPendingChange,
}: DropdownExpenseProps) {
    const { open } = useDrawerForm();
    const { weddingId } = usePage<BudgetPageProps>().props;
    const expectedCycle = usePlanningCycleVersion();
    const [error, setError] = useState('');
    const deleting = useRef(false);
    const payments =
        entry?.status === 'success' ? (entry.data?.expenses ?? []) : [];
    const canCreate =
        entry?.status === 'success' &&
        entry.data?.permissions.create_expense &&
        budget.permissions.update;
    const handleDelete = (expense: ExpenseDTO) => {
        if (
            pending ||
            deleting.current ||
            !expense.permissions.delete ||
            !budget.permissions.update
        )
            return;
        let termination: Record<string, string | boolean> = {};
        if (expense.obligation.eligible) {
            if (typeof expense.obligation.fingerprint !== 'string') return;
            if (
                !window.confirm(
                    'Kewajiban historis ini tercatat belum dibayar (0). OK: selesaikan kewajiban dengan bukti durable lalu hapus. Batal: pertahankan riwayat.',
                )
            )
                return;
            termination = {
                terminate_obligation: true,
                obligation_fingerprint: expense.obligation.fingerprint,
                idempotency_key: crypto.randomUUID(),
            };
        } else if (
            !window.confirm(
                'Hapus pengeluaran ini? Budget tetap dipertahankan.',
            )
        )
            return;
        deleting.current = true;
        onPendingChange(true);
        setError('');
        router.delete(
            withStringRouteIds(destroy.url)({
                wedding: weddingId,
                budget: budget.id,
                expense: expense.id,
            }),
            {
                preserveState: true,
                preserveScroll: true,
                data: { expected_cycle: expectedCycle, ...termination },
                onError: (errors) => setError(Object.values(errors).join(' ')),
                onFinish: () => {
                    deleting.current = false;
                    onPendingChange(false);
                },
            },
        );
    };
    const handleCreateExpenseForm = () => {
        if (!canCreate || pending) return;
        open({
            title: 'Create New Expenses',
            description:
                'Silahkan lengkapi data dibawah untuk membuat pengeluaran baru',
            guarded: true,
            scopeKey: weddingId,
            render: (controls) => (
                <ExpensesForm
                    {...controls}
                    budget={budget}
                />
            ),
        });
    };
    const handleEditExpenseForm = (expense: ExpenseDTO) => {
        if (
            !expense.permissions.update ||
            !budget.permissions.update ||
            pending
        )
            return;
        open({
            title: expense.name ?? expense.vendor_name ?? expense.description ?? 'Expense',
            description:
                'Silahkan lengkapi data dibawah untuk mengedit pengeluaran',
            guarded: true,
            scopeKey: weddingId,
            render: (controls) => (
                <ExpensesForm
                    {...controls}
                    budget={budget}
                    expense={expense}
                />
            ),
        });
    };
    if (!isExpanded) return null;
    return (
        <tr className="border-border bg-muted/20 border-b transition-all">
            <td colSpan={8} className="p-4 sm:p-6">
                <div className="border-border bg-card flex flex-col justify-between gap-5 rounded-lg border p-5 shadow-xs">
                    {/* Expenses Summary Section */}
                    <div className="flex w-full flex-row items-center md:flex-col md:items-start">
                        {/* Header */}
                        <h4 className="mb-6 text-base font-bold">
                            Ringkasan Pembayaran
                        </h4>
                        {/* Detail Summary */}
                        <div className="grid w-full grid-cols-1 gap-4">
                            {/* Total Paid */}
                            <div className="border-border bg-muted/30 flex w-full items-center gap-3.5 rounded-lg border p-4">
                                <div className="flex size-10 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                    <Wallet className="size-5" />
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs font-medium">
                                        Total Pembayaran
                                    </p>
                                    <p className="text-lg font-bold text-emerald-600 dark:text-emerald-400">
                                        {formatMoney(budget.total_paid_amount)}
                                    </p>
                                </div>
                            </div>
                            {/* Remaining Amount */}
                            <div className="border-border bg-muted/30 flex w-full items-center gap-3.5 rounded-lg border p-4">
                                <div className="flex size-10 items-center justify-center rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-400">
                                    <Receipt className="size-5" />
                                </div>
                                <div>
                                    <p className="text-muted-foreground text-xs font-medium">
                                        Sisa Pembayaran
                                    </p>
                                    <p className="text-lg font-bold text-rose-600 dark:text-rose-400">
                                        {formatMoney(budget.remaining_payment)}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="w-full space-y-5">
                        {/* Header & Add Payment Button */}
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 className="text-foreground text-base font-semibold">
                                    Daftar Pembayaran
                                </h4>
                                <p className="text-muted-foreground text-xs">
                                    Daftar pengeluaran dan vendor terkait
                                    anggaran ini
                                </p>
                            </div>
                            {/* Add Expenses Button */}
                            <Button
                                className="w-fit cursor-pointer gap-2"
                                onClick={handleCreateExpenseForm}
                                disabled={!canCreate || pending}
                            >
                                <Plus className="size-4" />
                                <span>Tambah Pembayaran</span>
                            </Button>
                        </div>
                        {error && (
                            <p
                                role="alert"
                                className="text-destructive text-sm"
                            >
                                {error}
                            </p>
                        )}
                        {(!entry || entry.status === 'loading') && (
                            <p
                                role="status"
                                className="text-muted-foreground animate-pulse text-sm"
                            >
                                Memuat pengeluaran...
                            </p>
                        )}
                        {entry?.status === 'error' && (
                            <div role="alert">
                                <p>{entry.error}</p>
                                <Button variant="outline" onClick={retry}>
                                    Coba lagi
                                </Button>
                            </div>
                        )}
                        {/* Payment Item List Table */}

                        <div className="border-border overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-xs">
                                {/* Table Header */}
                                <thead className="border-border bg-muted/50 text-muted-foreground border-b font-semibold uppercase">
                                    <tr className="divide-border divide-x">
                                        <th className="px-4 py-3">
                                            Expense Name
                                        </th>
                                        <th className="px-4 py-3">
                                            Mode
                                        </th>
                                        <th className="px-4 py-3">
                                            Vendor / Payee
                                        </th>
                                        <th className="px-4 py-3">
                                            Description
                                        </th>
                                        <th className="px-4 py-3">
                                            Expense Amount
                                        </th>
                                        <th className="px-4 py-3">
                                            Expense Date
                                        </th>
                                        <th className="px-4 py-3">
                                            Paid Amount
                                        </th>
                                        <th className="w-28 px-4 py-3 text-center">
                                            Action
                                        </th>
                                    </tr>
                                </thead>
                                {/* Table Content */}
                                <tbody className="divide-border divide-y">
                                    {payments.length > 0 ? (
                                        payments.map((item) => (
                                            <tr
                                                key={item.id}
                                                className="divide-border hover:bg-muted/30 divide-x transition-colors"
                                            >
                                                <td className="text-foreground px-4 py-3 font-medium">
                                                    {item.name ?? 'Nama belum diklasifikasikan'}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">
                                                    {expenseModeLabel(
                                                        item.mode,
                                                    )}
                                                </td>
                                                <td className="text-foreground px-4 py-3 font-medium">
                                                    {item.vendor_name ?? '—'}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">
                                                    {item.description ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 font-semibold text-emerald-600 dark:text-emerald-400">
                                                    {formatMoney(item.amount)}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">
                                                    {displayDate(
                                                        item.expense_date,
                                                    )}
                                                </td>
                                                <td className="text-muted-foreground px-4 py-3">
                                                    {formatMoney(item.paid_amount)}
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    {/* Action Button */}
                                                    <div className="flex items-center justify-center gap-1.5">
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            className="text-muted-foreground cursor-pointer hover:text-amber-500"
                                                            onClick={() =>
                                                                handleEditExpenseForm(
                                                                    item,
                                                                )
                                                            }
                                                            title="Edit Pembayaran"
                                                            disabled={
                                                                pending ||
                                                                !budget
                                                                    .permissions
                                                                    .update ||
                                                                !item
                                                                    .permissions
                                                                    .update
                                                            }
                                                        >
                                                            <PenBoxIcon />
                                                        </Button>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            className="text-muted-foreground hover:text-destructive cursor-pointer"
                                                            onClick={() =>
                                                                handleDelete(
                                                                    item,
                                                                )
                                                            }
                                                            title="Hapus Pembayaran"
                                                            disabled={
                                                                pending ||
                                                                !budget
                                                                    .permissions
                                                                    .update ||
                                                                !item
                                                                    .permissions
                                                                    .delete
                                                            }
                                                        >
                                                            <Trash2Icon />
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td
                                                colSpan={8}
                                                className="text-muted-foreground px-4 py-6 text-center"
                                            >
                                                {entry?.status === 'success'
                                                    ? 'Belum ada item pembayaran.'
                                                    : 'Pengeluaran belum dimuat.'}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </td>
        </tr>
    );
}
