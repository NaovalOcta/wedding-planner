import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TextArea } from '@/components/ui/input-text-area';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    store,
    update,
} from '@/actions/App/Http/Controllers/ExpenseController';
import { show as budgetShow } from '@/actions/App/Http/Controllers/BudgetController';
import type {
    BudgetDTO,
    BudgetPageProps,
    ExpenseDTO,
    VendorSelectorPage,
} from '@/types/project/budget';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import {
    expensePayload,
    localDate,
} from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

export default function ExpensesForm({
    budget,
    expense,
    close,
    complete,
    isCurrent,
    setGuard,
    protect,
}: DrawerControls & {
    budget: BudgetDTO;
    expense?: ExpenseDTO;
}) {
    const { weddingId, budgets, vendorSelector } =
        usePage<BudgetPageProps>().props;
    const [wedding] = useState(weddingId);
    const currentWedding = useRef(weddingId);
    currentWedding.current = weddingId;
    const expectedCycle = usePlanningCycleVersion();
    const editable =
        weddingId === wedding &&
        !!budgets.find((row) => row.id === budget.id)?.permissions.update &&
        (!expense || expense.permissions.update);
    const isManual = !expense || expense.source === 'manual';
    const capabilities = expense?.capabilities ?? {
        name: true,
        vendor: true,
        payee: true,
        amount: true,
        expense_date: true,
        paid_amount: true,
        description: true,
        notes: true,
        delete: false,
    };
    const [selectedVendor, setSelectedVendor] = useState<
        VendorSelectorPage['data'][number] | null
    >(expense?.vendor ?? null);
    const [vendorSearch, setVendorSearch] = useState('');
    const [vendorLoading, setVendorLoading] = useState(false);
    const [vendorError, setVendorError] = useState('');
    const [duplicateWarning, setDuplicateWarning] = useState(false);
    const [duplicateLoading, setDuplicateLoading] = useState(false);
    const [duplicateError, setDuplicateError] = useState('');
    const pendingRef = useRef(false);
    const cancel = useRef<(() => void) | null>(null);
    const selectorCancel = useRef<(() => void) | null>(null);
    const selectorGeneration = useRef(0);
    const duplicateRequest = useRef<AbortController | null>(null);
    const duplicateGeneration = useRef(0);
    const form = useForm({
        expected_cycle: expectedCycle,
        name: expense?.name ?? '',
        wedding_vendor_id: expense?.wedding_vendor_id ?? '',
        vendor_name: expense?.vendor_name ?? '',
        description: expense?.description ?? '',
        amount: expense?.amount ?? '',
        paid_amount: expense ? (expense.paid_amount ?? '') : '0',
        expense_date: expense?.expense_date ?? localDate(),
        notes: expense?.notes ?? '',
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

    const loadVendorSelector = useCallback(
        (search: string, pageNumber: number) => {
            if (
                !isCurrent() ||
                currentWedding.current !== wedding ||
                !isManual
            ) {
                return;
            }

            selectorCancel.current?.();
            const requestNumber = selectorGeneration.current + 1;
            selectorGeneration.current = requestNumber;
            setVendorLoading(true);
            setVendorError('');
            router.visit(
                withStringRouteIds(budgetShow.url)(
                    { wedding, budget: budget.id },
                    {
                        query: {
                            vendor_q: search,
                            vendor_page: String(pageNumber),
                            vendor_per_page: '20',
                        },
                    },
                ),
                {
                    only: ['vendorSelector'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                    onCancelToken: (token) => {
                        if (
                            requestNumber === selectorGeneration.current &&
                            currentWedding.current === wedding
                        ) {
                            selectorCancel.current = () => token.cancel();
                        } else {
                            token.cancel();
                        }
                    },
                    onError: (errors) => {
                        if (
                            isCurrent() &&
                            currentWedding.current === wedding &&
                            requestNumber === selectorGeneration.current
                        ) {
                            setVendorError(
                                Object.values(errors).join(' ') ||
                                    'Daftar Vendor tidak dapat dimuat.',
                            );
                        }
                    },
                    onHttpException: () => {
                        if (
                            isCurrent() &&
                            currentWedding.current === wedding &&
                            requestNumber === selectorGeneration.current
                        ) {
                            setVendorError(
                                'Daftar Vendor tidak dapat dimuat. Coba muat ulang.',
                            );
                        }

                        return false;
                    },
                    onNetworkError: () => {
                        if (
                            isCurrent() &&
                            currentWedding.current === wedding &&
                            requestNumber === selectorGeneration.current
                        ) {
                            setVendorError(
                                'Koneksi bermasalah saat memuat Vendor.',
                            );
                        }

                        return false;
                    },
                    onFinish: () => {
                        if (requestNumber === selectorGeneration.current) {
                            selectorCancel.current = null;
                            if (
                                isCurrent() &&
                                currentWedding.current === wedding
                            ) {
                                setVendorLoading(false);
                            }
                        }
                    },
                },
            );
        },
        [budget.id, isCurrent, isManual, wedding, weddingId],
    );
    useEffect(() => {
        if (isManual && editable && !vendorSelector) {
            loadVendorSelector('', 1);
        }

        return () => selectorCancel.current?.();
    }, [editable, isManual, loadVendorSelector, vendorSelector]);
    useEffect(() => () => cancel.current?.(), []);
    useEffect(() => () => selectorCancel.current?.(), []);

    const checkExpenseDuplicate = useCallback(
        async (name: string, vendorId: string) => {
            const requestNumber = duplicateGeneration.current + 1;
            duplicateGeneration.current = requestNumber;
            duplicateRequest.current?.abort();
            duplicateRequest.current = null;

            if (
                !editable ||
                !isManual ||
                name.trim() === '' ||
                vendorId === '' ||
                !isCurrent() ||
                currentWedding.current !== wedding
            ) {
                setDuplicateWarning(false);
                setDuplicateLoading(false);
                setDuplicateError('');

                return;
            }

            const controller = new AbortController();
            duplicateRequest.current = controller;
            setDuplicateWarning(false);
            setDuplicateLoading(true);
            setDuplicateError('');

            try {
                const response = await fetch(
                    withStringRouteIds(budgetShow.url)(
                        { wedding, budget: budget.id },
                        {
                            query: {
                                expense_duplicate_name: name.trim(),
                                expense_duplicate_vendor_id: vendorId,
                                ...(expense
                                    ? {
                                          expense_duplicate_exclude_id:
                                              expense.id,
                                      }
                                    : {}),
                            },
                        },
                    ),
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        cache: 'no-store',
                        signal: controller.signal,
                    },
                );

                if (!response.ok) {
                    throw new Error(
                        [401, 403, 404].includes(response.status)
                            ? 'Pemeriksaan duplikasi tidak tersedia.'
                            : 'Pemeriksaan duplikasi gagal. Anda tetap dapat melanjutkan.',
                    );
                }
                if (
                    !response.headers
                        .get('Content-Type')
                        ?.includes('application/json')
                ) {
                    throw new Error(
                        'Sesi berubah. Muat ulang halaman untuk memeriksa duplikasi.',
                    );
                }

                const result: unknown = await response.json();
                if (
                    !result ||
                    typeof result !== 'object' ||
                    typeof (result as { duplicate?: unknown }).duplicate !==
                        'boolean'
                ) {
                    throw new Error(
                        'Respons pemeriksaan duplikasi tidak valid.',
                    );
                }

                if (
                    requestNumber === duplicateGeneration.current &&
                    !controller.signal.aborted &&
                    isCurrent() &&
                    currentWedding.current === wedding
                ) {
                    setDuplicateWarning(
                        (result as { duplicate: boolean }).duplicate,
                    );
                }
            } catch (error) {
                if (
                    !controller.signal.aborted &&
                    requestNumber === duplicateGeneration.current &&
                    isCurrent() &&
                    currentWedding.current === wedding
                ) {
                    setDuplicateWarning(false);
                    setDuplicateError(
                        error instanceof Error
                            ? error.message
                            : 'Pemeriksaan duplikasi gagal. Anda tetap dapat melanjutkan.',
                    );
                }
            } finally {
                if (
                    requestNumber === duplicateGeneration.current &&
                    duplicateRequest.current === controller
                ) {
                    duplicateRequest.current = null;
                    setDuplicateLoading(false);
                }
            }
        },
        [budget.id, editable, expense, isCurrent, isManual, wedding],
    );

    useEffect(() => {
        const timeout = window.setTimeout(() => {
            void checkExpenseDuplicate(
                form.data.name,
                form.data.wedding_vendor_id,
            );
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            duplicateGeneration.current++;
            duplicateRequest.current?.abort();
            duplicateRequest.current = null;
        };
    }, [
        checkExpenseDuplicate,
        form.data.name,
        form.data.wedding_vendor_id,
    ]);

    const vendorOptions = [...(vendorSelector?.data ?? [])];
    if (
        selectedVendor &&
        !vendorOptions.some((vendor) => vendor.id === selectedVendor.id)
    ) {
        vendorOptions.unshift(selectedVendor);
    }
    const modeLabel = expense
        ? {
              manual_linked: 'Manual · Vendor tertaut',
              manual_unlinked: 'Manual · Vendor bebas',
              auto_active: 'Otomatis · Kesepakatan Vendor',
              auto_cancelled: 'Otomatis · Vendor dibatalkan',
              historical: 'Historis · Kesepakatan Vendor',
          }[expense.mode]
        : 'Manual';
    const payeeEditable =
        editable &&
        isManual &&
        form.data.wedding_vendor_id === '';
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!editable || pendingRef.current || !isCurrent()) return;
        let payload: Record<string, string | null>;
        try {
            payload = expensePayload(form.data, expense, expectedCycle);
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
        form.transform(() => payload);
        const options = {
            preserveState: true,
            preserveScroll: true,
            onCancelToken: (token: { cancel: () => void }) => {
                cancel.current = () => token.cancel();
            },
            onSuccess: () => {
                if (isCurrent()) complete();
            },
            onFinish: () => {
                pendingRef.current = false;
                cancel.current = null;
            },
        };
        const args = { wedding, budget: budget.id };
        if (expense) {
            form.patch(
                withStringRouteIds(update.url)({
                    ...args,
                    expense: expense.id,
                }),
                options,
            );
        } else {
            form.post(withStringRouteIds(store.url)(args), options);
        }
    };
    const fieldError = (name: string) =>
        form.errors[name as keyof typeof form.errors] ? (
            <p role="alert" className="text-destructive text-sm">
                {form.errors[name as keyof typeof form.errors]}
            </p>
        ) : null;

    return (
        <form className="space-y-4 p-4" onSubmit={submit}>
            {expense && (
                <p className="text-muted-foreground text-sm" role="status">
                    {modeLabel}
                </p>
            )}
            <fieldset
                disabled={form.processing || !editable}
                className="space-y-4"
            >
                <div>
                    <label
                        htmlFor="name"
                        className="mb-1 block text-sm font-medium"
                    >
                        Expense Name <span className="text-destructive">*</span>
                    </label>
                    <Input
                        id="name"
                        name="name"
                        value={form.data.name}
                        readOnly={!capabilities.name}
                        required={isManual}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Masukkan nama pengeluaran"
                    />
                    {fieldError('name')}
                </div>
                {duplicateWarning && (
                    <p role="status" className="text-muted-foreground text-sm">
                        Expense dengan Vendor dan nama yang sama sudah
                        tercatat dalam Wedding ini. Anda tetap dapat
                        melanjutkan; Expense tidak akan digabung atau
                        dihapus otomatis.
                    </p>
                )}
                {duplicateLoading && (
                    <p role="status" className="animate-pulse text-sm">
                        Memeriksa Expense lain dalam Wedding ini…
                    </p>
                )}
                {duplicateError && (
                    <p role="alert" className="text-muted-foreground text-sm">
                        {duplicateError} Form tetap dapat disimpan.
                    </p>
                )}
                <div className="space-y-2">
                    <label
                        htmlFor="wedding_vendor_id"
                        className="mb-1 block text-sm font-medium"
                    >
                        Vendor (opsional)
                    </label>
                    <div className="flex gap-2">
                        <Input
                            aria-label="Cari Vendor"
                            value={vendorSearch}
                            disabled={!capabilities.vendor || vendorLoading}
                            onChange={(event) =>
                                setVendorSearch(event.target.value)
                            }
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    loadVendorSelector(vendorSearch, 1);
                                }
                            }}
                            placeholder="Cari Vendor dalam Wedding ini"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            disabled={
                                !capabilities.vendor ||
                                vendorLoading ||
                                !editable
                            }
                            onClick={() =>
                                loadVendorSelector(vendorSearch, 1)
                            }
                        >
                            Cari
                        </Button>
                    </div>
                    <Select
                        value={form.data.wedding_vendor_id || '__none__'}
                        onValueChange={(value) => {
                            if (value === '__none__') {
                                form.setData('wedding_vendor_id', '');
                                setSelectedVendor(null);
                                return;
                            }
                            const selected = vendorOptions.find(
                                (vendor) => vendor.id === value,
                            );
                            if (selected) {
                                form.setData({
                                    ...form.data,
                                    wedding_vendor_id: selected.id,
                                    vendor_name: selected.vendor_name,
                                });
                                setSelectedVendor(selected);
                            }
                        }}
                        disabled={!capabilities.vendor || !editable}
                    >
                        <SelectTrigger
                            id="wedding_vendor_id"
                            className="w-full"
                        >
                            <SelectValue placeholder="Tanpa Vendor tertaut" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__none__">
                                Tanpa Vendor tertaut
                            </SelectItem>
                            {vendorOptions.map((vendor) => (
                                <SelectItem key={vendor.id} value={vendor.id}>
                                    {vendor.vendor_name} ·{' '}
                                    {vendor.budget_category.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <p className="text-muted-foreground text-xs">
                        Semua Vendor dalam Wedding tersedia; nama mirip tidak
                        akan menggabungkan Expense.
                    </p>
                    {vendorLoading && (
                        <p role="status" className="animate-pulse text-sm">
                            Memuat Vendor…
                        </p>
                    )}
                    {vendorError && (
                        <p role="alert" className="text-destructive text-sm">
                            {vendorError}
                        </p>
                    )}
                    {vendorSelector && vendorSelector.meta.total > 0 && (
                        <div className="flex items-center justify-between text-sm">
                            <span>
                                Halaman {vendorSelector.meta.current_page} dari{' '}
                                {vendorSelector.meta.last_page}
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        vendorLoading ||
                                        vendorSelector.meta.current_page <= 1
                                    }
                                    onClick={() =>
                                        loadVendorSelector(
                                            vendorSearch,
                                            vendorSelector.meta.current_page - 1,
                                        )
                                    }
                                >
                                    Sebelumnya
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        vendorLoading ||
                                        vendorSelector.meta.current_page >=
                                            vendorSelector.meta.last_page
                                    }
                                    onClick={() =>
                                        loadVendorSelector(
                                            vendorSearch,
                                            vendorSelector.meta.current_page + 1,
                                        )
                                    }
                                >
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    )}
                    {!vendorLoading && vendorSelector?.meta.total === 0 && (
                        <p className="text-muted-foreground text-sm">
                            Belum ada Vendor dalam Wedding ini.
                        </p>
                    )}
                    {fieldError('wedding_vendor_id')}
                </div>
                <div>
                    <label
                        htmlFor="vendor_name"
                        className="mb-1 block text-sm font-medium"
                    >
                        Nama Vendor / Payee
                    </label>
                    <Input
                        id="vendor_name"
                        name="vendor_name"
                        value={form.data.vendor_name}
                        readOnly={!payeeEditable}
                        onChange={(event) =>
                            form.setData('vendor_name', event.target.value)
                        }
                        placeholder="Nama Vendor atau penerima pembayaran"
                    />
                    {fieldError('vendor_name')}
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
                        inputMode="numeric"
                        value={form.data.amount}
                        readOnly={!capabilities.amount}
                        onChange={(event) =>
                            form.setData('amount', event.target.value)
                        }
                        required={isManual}
                        placeholder="Masukkan jumlah"
                    />
                    {fieldError('amount')}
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
                        readOnly={!capabilities.expense_date}
                        onChange={(event) =>
                            form.setData('expense_date', event.target.value)
                        }
                        required={isManual}
                    />
                    {fieldError('expense_date')}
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
                        inputMode="numeric"
                        value={form.data.paid_amount}
                        readOnly={!capabilities.paid_amount}
                        onChange={(event) =>
                            form.setData('paid_amount', event.target.value)
                        }
                        required={!expense}
                        placeholder={
                            expense?.paid_amount === null
                                ? 'Belum diketahui'
                                : '0'
                        }
                    />
                    {expense?.paid_amount === null && (
                        <p className="text-muted-foreground text-xs">
                            Kosong mempertahankan pembayaran yang belum
                            diketahui; isi angka hanya jika ada koreksi.
                        </p>
                    )}
                    {fieldError('paid_amount')}
                </div>
                <div>
                    <label
                        htmlFor="description"
                        className="mb-1 block text-sm font-medium"
                    >
                        Description (opsional)
                    </label>
                    <TextArea
                        id="description"
                        name="description"
                        value={form.data.description}
                        readOnly={!capabilities.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        placeholder="Keterangan tambahan (opsional)"
                    />
                    {fieldError('description')}
                </div>
                <div>
                    <label
                        htmlFor="notes"
                        className="mb-1 block text-sm font-medium"
                    >
                        Notes
                    </label>
                    <TextArea
                        id="notes"
                        name="notes"
                        value={form.data.notes}
                        readOnly={!capabilities.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        placeholder="Catatan tambahan (opsional)"
                    />
                    {fieldError('notes')}
                </div>
            </fieldset>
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
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing || !editable}>
                    {form.processing ? 'Menyimpan…' : 'Submit'}
                </Button>
            </div>
        </form>
    );
}
