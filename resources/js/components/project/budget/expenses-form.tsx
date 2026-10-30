import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    collectGeneralErrors,
    formatIdr,
    parseMoneyInput,
    toExpenseFormValues,
    toExpensePayload,
    validationMessage,
} from '@/lib/budget-management';
import { store, update } from '@/routes/weddings/budgets/expenses';
import type {
    ExpenseDto,
    ExpenseFieldKey,
    ExpenseFormValues,
    PendingMutationRef,
} from '@/types/project/budget';

const fields: readonly ExpenseFieldKey[] = [
    'vendor_name',
    'amount',
    'expense_date',
    'description',
    'notes',
];
type Props = {
    weddingId: number;
    budgetId: number;
    expense?: ExpenseDto;
    pendingRef: PendingMutationRef;
    close: () => void;
    dismiss: () => void;
};
export default function ExpensesForm({
    weddingId,
    budgetId,
    expense,
    pendingRef,
    close,
    dismiss,
}: Props) {
    const form = useForm<ExpenseFormValues>(toExpenseFormValues(expense));
    const [generalErrors, setGeneralErrors] = useState<Record<string, string>>(
        {},
    );
    const mounted = useRef(false);
    const needsErrorFocus = useRef(false);
    const root = useRef<HTMLFormElement>(null);
    const linked = expense?.wedding_vendor_id != null;
    const summaryErrors = {
        ...generalErrors,
        ...(linked && form.errors.vendor_name
            ? { vendor_name: validationMessage(form.errors.vendor_name) }
            : {}),
    };
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useEffect(() => {
        if (
            needsErrorFocus.current &&
            !form.processing &&
            (Object.values(form.errors).some(Boolean) ||
                Object.keys(generalErrors).length > 0)
        ) {
            (
                root.current?.querySelector<HTMLElement>(
                    '[aria-invalid="true"]:not(:disabled)',
                ) ?? root.current?.querySelector<HTMLElement>('[role="alert"]')
            )?.focus();
            needsErrorFocus.current = false;
        }
    }, [form.errors, generalErrors, form.processing]);
    const inputProps = (key: ExpenseFieldKey) => ({
        id: `expense-${key}`,
        name: key,
        value: form.data[key],
        'aria-invalid': !!form.errors[key],
        'aria-describedby': form.errors[key]
            ? `expense-${key}-error`
            : undefined,
        onChange: (
            event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => {
            form.setData(key, event.target.value);
            form.clearErrors(key);
        },
    });
    const error = (key: ExpenseFieldKey) => (
        <InputError
            id={`expense-${key}-error`}
            message={validationMessage(form.errors[key])}
        />
    );
    const preview = parseMoneyInput(form.data.amount);
    return (
        <form
            ref={root}
            noValidate
            className="space-y-5 p-6"
            onSubmit={(event) => {
                event.preventDefault();
                if (pendingRef.current || form.processing) {
                    return;
                }
                form.clearErrors();
                setGeneralErrors({});
                form.transform(() => ({}));
                const result = toExpensePayload(form.data, expense);
                if (!result.ok) {
                    needsErrorFocus.current = true;
                    for (const key of fields) {
                        const message = result.errors[key];
                        if (message) {
                            form.setError(key, message);
                        }
                    }
                    return;
                }
                form.transform(() => result.payload);
                pendingRef.current = true;
                try {
                    form.submit(
                        expense
                            ? update.patch({
                                  wedding: weddingId,
                                  budget: budgetId,
                                  expense: expense.id,
                              })
                            : store({ wedding: weddingId, budget: budgetId }),
                        {
                            preserveState: true,
                            preserveScroll: true,
                            onStart: () => {
                                pendingRef.current = true;
                            },
                            onError: (errors) => {
                                if (mounted.current) {
                                    needsErrorFocus.current = true;
                                    setGeneralErrors(
                                        collectGeneralErrors(errors, fields),
                                    );
                                }
                            },
                            onCancel: () => {
                                pendingRef.current = false;
                                form.transform(() => ({}));
                            },
                            onFinish: () => {
                                pendingRef.current = false;
                                form.transform(() => ({}));
                            },
                            onSuccess: (page) => {
                                const destination = page.props.budget;
                                if (
                                    page.component === 'budgets/show' &&
                                    page.props.weddingId === weddingId &&
                                    typeof destination === 'object' &&
                                    destination !== null &&
                                    'id' in destination &&
                                    destination.id === budgetId
                                ) {
                                    toast.success(
                                        'Pengeluaran berhasil disimpan.',
                                    );
                                    close();
                                }
                            },
                        },
                    );
                } catch (error) {
                    pendingRef.current = false;
                    form.transform(() => ({}));
                    throw error;
                }
            }}
        >
            {Object.keys(summaryErrors).length > 0 && (
                <div
                    role="alert"
                    tabIndex={-1}
                    className="border-destructive rounded-md border p-3"
                >
                    {Object.entries(summaryErrors).map(([key, message]) => (
                        <InputError key={key} message={`${key}: ${message}`} />
                    ))}
                </div>
            )}
            <fieldset disabled={form.processing} className="min-w-0 space-y-5">
                <legend className="sr-only">Pengeluaran</legend>
                <div className="space-y-2">
                    <Label htmlFor="expense-description">Deskripsi</Label>
                    <Input {...inputProps('description')} />
                    {error('description')}
                </div>
                <div className="space-y-2">
                    <Label htmlFor="expense-amount">Nominal (Rupiah)</Label>
                    <Input {...inputProps('amount')} inputMode="numeric" />
                    {error('amount')}
                    <p className="text-muted-foreground text-xs">
                        Digit utuh tanpa pemisah.{' '}
                        {preview.ok ? formatIdr(preview.value) : ''}
                    </p>
                </div>
                <div className="space-y-2">
                    <Label htmlFor="expense-expense_date">
                        Tanggal pengeluaran
                    </Label>
                    <Input {...inputProps('expense_date')} type="date" />
                    {error('expense_date')}
                </div>
                {linked ? (
                    <div className="space-y-2">
                        <p className="text-sm font-medium">Vendor terkait</p>
                        <p
                            id="expense-vendor-snapshot"
                            aria-describedby={
                                form.errors.vendor_name
                                    ? 'expense-vendor_name-error'
                                    : undefined
                            }
                            className="rounded-md border p-3 text-sm wrap-anywhere"
                        >
                            {expense.vendor_name ?? '—'}
                        </p>
                        {error('vendor_name')}
                        <p className="text-muted-foreground text-xs">
                            Hubungan Vendor dan nama historis dipertahankan.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-2">
                        <Label htmlFor="expense-vendor_name">
                            Nama Vendor (opsional)
                        </Label>
                        <Input {...inputProps('vendor_name')} />
                        {error('vendor_name')}
                    </div>
                )}
                <div className="space-y-2">
                    <Label htmlFor="expense-notes">Catatan (opsional)</Label>
                    <textarea
                        {...inputProps('notes')}
                        className="border-input min-h-24 w-full rounded-md border bg-transparent p-3 text-sm"
                    />
                    {error('notes')}
                </div>
            </fieldset>
            <div className="flex justify-end gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    onClick={dismiss}
                >
                    Batal
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Menyimpan…' : 'Simpan Pengeluaran'}
                </Button>
            </div>
        </form>
    );
}
