import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    collectGeneralErrors,
    formatIdr,
    parseMoneyInput,
    toBudgetFormValues,
    toBudgetPayload,
    validationMessage,
} from '@/lib/budget-management';
import { store, update } from '@/routes/weddings/budgets';
import type {
    BudgetCategoryDto,
    BudgetDto,
    BudgetFieldKey,
    BudgetFormValues,
    CategoryMode,
    PendingMutationRef,
} from '@/types/project/budget';

const fields: readonly BudgetFieldKey[] = [
    'name',
    'estimated_amount',
    'notes',
    'budget_category_id',
    'custom_category_name',
];
type Props = {
    weddingId: number;
    budget?: BudgetDto;
    availableCategories: BudgetCategoryDto[];
    canCreateCustomCategory: boolean;
    pendingRef: PendingMutationRef;
    close: () => void;
    dismiss: () => void;
};

export default function BudgetForm({
    weddingId,
    budget,
    availableCategories,
    canCreateCustomCategory,
    pendingRef,
    close,
    dismiss,
}: Props) {
    const form = useForm<BudgetFormValues>(toBudgetFormValues(budget));
    const [mode, setMode] = useState<CategoryMode>(
        budget ? 'persisted' : 'none',
    );
    const [generalErrors, setGeneralErrors] = useState<Record<string, string>>(
        {},
    );
    const mounted = useRef(false);
    const needsErrorFocus = useRef(false);
    const root = useRef<HTMLFormElement>(null);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    const inactiveErrors = {
        ...(mode !== 'persisted' && form.errors.budget_category_id
            ? {
                  budget_category_id: validationMessage(
                      form.errors.budget_category_id,
                  ),
              }
            : {}),
        ...(mode !== 'draft' && form.errors.custom_category_name
            ? {
                  custom_category_name: validationMessage(
                      form.errors.custom_category_name,
                  ),
              }
            : {}),
    };
    const summaryErrors = { ...generalErrors, ...inactiveErrors };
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
    const change = (key: BudgetFieldKey, value: string) => {
        form.setData(key, value);
        form.clearErrors(key);
    };
    const transition = (next: string) => {
        const nextMode =
            next === 'draft' ? 'draft' : next === 'none' ? 'none' : 'persisted';
        setMode(nextMode);
        form.setData({
            ...form.data,
            budget_category_id: nextMode === 'persisted' ? next : '',
            custom_category_name: '',
        });
        form.clearErrors('budget_category_id', 'custom_category_name');
        setGeneralErrors((previous) =>
            Object.fromEntries(
                Object.entries(previous).filter(
                    ([key]) => key !== 'budget_category',
                ),
            ),
        );
    };
    const inputProps = (key: BudgetFieldKey) => ({
        id: `budget-${key}`,
        name: key,
        value: form.data[key],
        'aria-invalid': !!form.errors[key],
        'aria-describedby': form.errors[key]
            ? `budget-${key}-error`
            : undefined,
        onChange: (
            event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>,
        ) => change(key, event.target.value),
    });
    const error = (key: BudgetFieldKey) => (
        <InputError
            id={`budget-${key}-error`}
            message={validationMessage(form.errors[key])}
        />
    );
    const preview = parseMoneyInput(form.data.estimated_amount);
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
                const result = toBudgetPayload(
                    form.data,
                    mode,
                    availableCategories,
                );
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
                        budget
                            ? update.patch({
                                  wedding: weddingId,
                                  budget: budget.id,
                              })
                            : store(weddingId),
                        {
                            preserveScroll: true,
                            preserveState: true,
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
                                    (!budget || destination.id === budget.id)
                                ) {
                                    toast.success('Budget berhasil disimpan.');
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
                <legend className="sr-only">Budget</legend>
                <div className="space-y-2">
                    <Label htmlFor="budget-name">Nama Budget</Label>
                    <Input {...inputProps('name')} />
                    {error('name')}
                </div>
                <div className="space-y-2">
                    <Label htmlFor="budget-estimated_amount">
                        Estimasi (Rupiah)
                    </Label>
                    <Input
                        {...inputProps('estimated_amount')}
                        inputMode="numeric"
                    />
                    {error('estimated_amount')}
                    <p className="text-muted-foreground text-xs">
                        Digit utuh tanpa pemisah.{' '}
                        {preview.ok ? formatIdr(preview.value) : ''}
                    </p>
                </div>
                <div className="space-y-2">
                    <Label htmlFor="budget-budget_category_id">Kategori</Label>
                    <Select
                        value={
                            mode === 'draft'
                                ? 'draft'
                                : form.data.budget_category_id || 'none'
                        }
                        onValueChange={transition}
                    >
                        <SelectTrigger
                            id="budget-budget_category_id"
                            aria-invalid={
                                mode !== 'draft' &&
                                !!form.errors.budget_category_id
                            }
                            aria-describedby={
                                mode !== 'draft' &&
                                form.errors.budget_category_id
                                    ? 'budget-budget_category_id-error'
                                    : undefined
                            }
                        >
                            <SelectValue placeholder="Pilih kategori" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">Pilih kategori</SelectItem>
                            {availableCategories.map((category) => (
                                <SelectItem
                                    key={category.id}
                                    value={String(category.id)}
                                >
                                    {category.name}
                                </SelectItem>
                            ))}
                            {canCreateCustomCategory && (
                                <SelectItem value="draft">
                                    + Kategori khusus baru
                                </SelectItem>
                            )}
                        </SelectContent>
                    </Select>
                    {mode !== 'draft' && error('budget_category_id')}
                    {availableCategories.length === 0 && (
                        <p className="text-muted-foreground text-xs">
                            Belum ada kategori tersedia.
                        </p>
                    )}
                </div>
                {mode === 'draft' && (
                    <div className="space-y-2">
                        <Label htmlFor="budget-custom_category_name">
                            Nama kategori khusus
                        </Label>
                        <Input {...inputProps('custom_category_name')} />
                        {error('custom_category_name')}
                        <p className="text-muted-foreground text-xs">
                            Kategori dibuat bersama Budget setelah penyimpanan
                            berhasil.
                        </p>
                    </div>
                )}
                <div className="space-y-2">
                    <Label htmlFor="budget-notes">Catatan (opsional)</Label>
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
                    {form.processing ? 'Menyimpan…' : 'Simpan Budget'}
                </Button>
            </div>
        </form>
    );
}
