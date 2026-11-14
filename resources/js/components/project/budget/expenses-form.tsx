import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TextArea } from '@/components/ui/input-text-area';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/ExpenseController';
import type {
    BudgetDTO,
    BudgetPageProps,
    ExpenseDTO,
} from '@/types/project/budget';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import { expensePayload, localDate } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

export default function ExpensesForm({
    budget,
    expense,
    close,
    complete,
    isCurrent,
    setGuard,
    protect,
}: DrawerControls & { budget: BudgetDTO; expense?: ExpenseDTO }) {
    const { weddingId, budgets } = usePage<BudgetPageProps>().props;
    const [wedding] = useState(weddingId);
    const pendingRef = useRef(false);
    const editable =
        weddingId === wedding &&
        !!budgets.find((row) => row.id === budget.id)?.permissions.update &&
        (!expense || expense.permissions.update);
    const expectedCycle = usePlanningCycleVersion();
    const form = useForm({
        expected_cycle: expectedCycle,
        vendor_name: expense?.vendor_name ?? '',
        description: expense?.description ?? '',
        amount: expense?.amount ?? '',
        paid_amount: expense ? (expense.paid_amount ?? '') : '0',
        expense_date: expense?.expense_date ?? localDate(),
    });
    const liveGuard = useRef({ dirty: form.isDirty, pending: form.processing });
    liveGuard.current = { dirty: form.isDirty, pending: form.processing };
    useEffect(
        () =>
            protect(() => {
                if (pendingRef.current || liveGuard.current.pending) return 'pending';
                return liveGuard.current.dirty ? 'dirty' : 'clean';
            }),
        [protect],
    );
    useEffect(
        () => setGuard({ dirty: form.isDirty, pending: form.processing }),
        [form.isDirty, form.processing, setGuard],
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!editable || pendingRef.current || !isCurrent()) return;
        try {
            const payload = expensePayload(form.data, expense, expectedCycle);
            form.transform(() => payload);
        } catch (error) {
            form.setError(
                'paid_amount',
                error instanceof Error
                    ? error.message
                    : 'Periksa data pembayaran.',
            );
            return;
        }
        pendingRef.current = true;
        const options = {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                if (isCurrent()) complete();
            },
            onFinish: () => {
                pendingRef.current = false;
            },
        };
        const args = { wedding, budget: budget.id };
        if (expense)
            form.patch(withStringRouteIds(update.url)({ ...args, expense: expense.id }), options);
        else form.post(withStringRouteIds(store.url)(args), options);
    };
    return (
        <form className="space-y-4 p-4" onSubmit={submit}>
            <fieldset
                disabled={form.processing || !editable}
                className="space-y-4"
            >
                <div>
                    <label
                        htmlFor="vendor_name"
                        className="mb-1 block text-sm font-medium"
                    >
                        Vendor Name
                    </label>
                    <Input
                        id="vendor_name"
                        name="vendor_name"
                        value={form.data.vendor_name}
                        readOnly={!!expense?.wedding_vendor_id}
                        onChange={(event) =>
                            form.setData('vendor_name', event.target.value)
                        }
                        placeholder="Masukkan nama Vendor disini"
                    />
                </div>
                <div>
                    <label
                        htmlFor="expense_date"
                        className="mb-1 block text-sm font-medium"
                    >
                        Expense Date
                    </label>
                    <Input
                        id="expense_date"
                        name="expense_date"
                        type="date"
                        value={form.data.expense_date}
                        onChange={(event) =>
                            form.setData('expense_date', event.target.value)
                        }
                        required
                    />
                </div>
                <div>
                    <label
                        htmlFor="description"
                        className="mb-1 block text-sm font-medium"
                    >
                        Description
                    </label>
                    <TextArea
                        id="description"
                        name="description"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        placeholder="Masukkan deskripsi disini"
                        required
                    />
                </div>
                <div>
                    <label
                        htmlFor="amount"
                        className="mb-1 block text-sm font-medium"
                    >
                        Expense Amount
                    </label>
                    <Input
                        id="amount"
                        name="amount"
                        type="text"
                        inputMode="numeric"
                        value={form.data.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        placeholder="Masukkan jumlah"
                        required
                    />
                </div>
                <div>
                    <label
                        htmlFor="paid_amount"
                        className="mb-1 block text-sm font-medium"
                    >
                        Paid Amount
                    </label>
                    <Input
                        id="paid_amount"
                        name="paid_amount"
                        type="text"
                        inputMode="numeric"
                        value={form.data.paid_amount}
                        onChange={(event) =>
                            form.setData('paid_amount', event.target.value)
                        }
                        required={!expense || expense.paid_amount !== null}
                        placeholder={
                            expense?.paid_amount === null
                                ? 'Belum diketahui'
                                : '0'
                        }
                    />
                    {expense?.paid_amount === null && (
                        <p className="text-muted-foreground text-xs">
                            Kosong mempertahankan pembayaran yang belum
                            diketahui.
                        </p>
                    )}
                </div>
            </fieldset>
            {Object.entries(form.errors).map(([key, message]) => (
                <p key={key} role="alert" className="text-destructive text-sm">
                    {message}
                </p>
            ))}
            {!editable && (
                <p role="alert">
                    Akses perubahan pengeluaran tidak tersedia. Muat ulang data.
                </p>
            )}
            <div className="flex flex-col justify-start gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    disabled={form.processing}
                    className="hover:text-accent"
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing || !editable}>
                    Submit
                </Button>
            </div>
        </form>
    );
}
