import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import CategoryControl from '@/components/project/budget/category-control';
import { categoryMutationTarget } from '@/lib/budget';
import {
    update as renameCategory,
    destroy as destroyCategory,
} from '@/actions/App/Http/Controllers/BudgetCategoryController';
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
} from '@/actions/App/Http/Controllers/WeddingVendorController';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import type {
    WeddingVendorDTO,
    WeddingVendorIndexProps,
} from '@/types/project/vendor';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';
import {
    vendorPayload,
    vendorQuery,
    vendorBookingLabels,
    vendorPriorityLabels,
    type VendorDraft,
} from '@/lib/wedding-vendor';

export default function VendorForm({
    vendor,
    close,
    complete,
    setGuard,
    protect,
    isCurrent,
}: DrawerControls & { vendor?: WeddingVendorDTO }) {
    const page = usePage<WeddingVendorIndexProps>();
    const {
        weddingId,
        defaults,
        availableCategories: categories,
        permissions,
        vendors,
        filters,
    } = page.props;
    const expectedCycle = usePlanningCycleVersion();
    const [wedding] = useState(weddingId);
    const [initial] = useState<VendorDraft>(() => ({
        vendor_name: vendor?.vendor_name ?? '',
        category:
            vendor?.budget_category.id ?? defaults.budget_category_id ?? '',
        custom_category_name: '',
        booking_status: vendor?.booking_status ?? defaults.booking_status,
        priority: vendor?.priority ?? defaults.priority,
        agreed_price: vendor?.agreed_price ?? '',
        contact_person: vendor?.contact_person ?? '',
        phone_number: vendor?.phone_number ?? '',
        email: vendor?.email ?? '',
        notes: vendor?.notes ?? '',
    }));
    const [draft, setDraft] = useState(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pending, setPending] = useState(false);
    const [ambiguous, setAmbiguous] = useState(false);
    const [categoryName, setCategoryName] = useState('');
    const [isSelectOpen, setIsSelectOpen] = useState(false);
    const [editCategory, setEditCategory] = useState('');
    const [editTarget, setEditTarget] = useState<string | null>(null);
    const [categoryError, setCategoryError] = useState('');
    const [categoryAmbiguous, setCategoryAmbiguous] = useState(false);
    const currentWedding = useRef(weddingId);
    currentWedding.current = weddingId;
    const pendingRef = useRef(false);
    const cancel = useRef<(() => void) | null>(null);
    const dirty =
        JSON.stringify(draft) !== JSON.stringify(initial) ||
        categoryName !== '' ||
        editTarget !== null;
    const editable =
        wedding === weddingId &&
        (vendor
            ? vendors.data.find((row) => row.id === vendor.id)?.permissions
                  .update
            : permissions.create);
    const live = useRef({ dirty, pending });
    live.current = { dirty, pending };
    useEffect(() => setGuard({ dirty, pending }), [dirty, pending, setGuard]);
    useEffect(
        () =>
            protect(() =>
                pendingRef.current || live.current.pending
                    ? 'pending'
                    : live.current.dirty
                      ? 'dirty'
                      : 'clean',
            ),
        [protect],
    );
    useEffect(() => () => cancel.current?.(), []);
    const change = (key: keyof VendorDraft, value: string) =>
        setDraft((current) => ({ ...current, [key]: value }));
    const categoryCurrent = () =>
        isCurrent() && currentWedding.current === wedding;
    useEffect(() => {
        if (
            draft.category &&
            draft.category !== '__draft__' &&
            !categories.some((category) => category.id === draft.category)
        ) {
            setDraft((current) => ({ ...current, category: '' }));
            setCategoryError(
                'Kategori tidak lagi tersedia. Pilih kategori lain.',
            );
        }
    }, [categories, draft.category]);
    const addCategory = () => {
        const name = categoryName.trim();
        if (!name || pendingRef.current || !editable || ambiguous) return;
        const existing = categories.find((category) => category.name === name);
        setDraft((current) => ({
            ...current,
            category: existing?.id ?? '__draft__',
            custom_category_name: existing ? '' : name,
        }));
        setCategoryName('');
        setIsSelectOpen(false);
    };
    const categoryMutation = (deleting: boolean) => {
        const target = categoryMutationTarget(
            categories,
            draft.category,
            editTarget,
            deleting,
        );
        if (
            !target ||
            pendingRef.current ||
            !editable ||
            ambiguous ||
            !categoryCurrent()
        )
            return;
        if (deleting && !window.confirm('Hapus kategori ini?')) return;
        pendingRef.current = true;
        setPending(true);
        setCategoryError('');
        const uncertainCategory = () => {
            if (categoryCurrent()) {
                setAmbiguous(true);
                setCategoryAmbiguous(true);
                setCategoryError(
                    'Koneksi terputus. Periksa kategori sebelum mencoba lagi.',
                );
            }
            return false;
        };
        router.visit(
            deleting
                ? withStringRouteIds(destroyCategory.url)({ wedding, budget_category: target.id })
                : withStringRouteIds(renameCategory.url)({ wedding, budget_category: target.id }),
            {
                method: deleting ? 'delete' : 'patch',
                data: deleting ? { expected_cycle: expectedCycle } : { expected_cycle: expectedCycle, name: editCategory },
                headers: {
                    'X-Category-Origin': 'vendor',
                    'X-WV-Index-Query': vendorQuery(filters),
                },
                preserveState: true,
                preserveScroll: true,
                preserveErrors: true,
                errorBag: 'budgetCategory',
                onCancelToken: (token) => {
                    cancel.current = () => token.cancel();
                },
                onSuccess: () => {
                    if (!categoryCurrent()) return;
                    if (deleting)
                        setDraft((current) =>
                            current.category === target.id
                                ? { ...current, category: '' }
                                : current,
                        );
                    setEditTarget(null);
                },
                onError: (next) => {
                    if (categoryCurrent())
                        setCategoryError(Object.values(next).join(' '));
                },
                onHttpException: (response) => {
                    if (![401, 403, 404, 419, 422].includes(response.status))
                        return uncertainCategory();
                    if (categoryCurrent()) {
                        setAmbiguous(true);
                        setCategoryAmbiguous(true);
                        setCategoryError(
                            'Kategori atau izin telah berubah. Periksa daftar terbaru sebelum melanjutkan.',
                        );
                    }
                    return false;
                },
                onNetworkError: uncertainCategory,
                onCancel: uncertainCategory,
                onFinish: () => {
                    pendingRef.current = false;
                    if (categoryCurrent()) setPending(false);
                },
            },
        );
    };
    const uncertain = () => {
        if (isCurrent()) {
            setAmbiguous(true);
            setErrors({
                vendor: 'Hasil penyimpanan belum dapat dipastikan. Muat ulang daftar dan periksa hasil sebelum membuat permintaan baru. Data yang tidak tampil pada filter belum tentu tidak tersimpan.',
            });
        }
        return false;
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!editable || !isCurrent() || pendingRef.current || ambiguous)
            return;
        if (
            draft.agreed_price !== '' &&
            !/^\d{1,15}$/.test(draft.agreed_price)
        ) {
            setErrors({
                agreed_price: 'Masukkan bilangan bulat sampai 999999999999999.',
            });
            return;
        }
        if (
            !draft.category ||
            (draft.category === '__draft__'
                ? !draft.custom_category_name.trim()
                : !categories.some(
                      (category) => category.id === draft.category,
                  ))
        ) {
            setErrors({ budget_category_id: 'Pilih kategori.' });
            return;
        }
        pendingRef.current = true;
        setPending(true);
        setErrors({});
        router.visit(
            vendor
                ? withStringRouteIds(update.url)({ wedding, weddingVendor: vendor.id })
                : withStringRouteIds(store.url)({ wedding }),
            {
                method: vendor ? 'patch' : 'post',
                data: vendorPayload(draft, vendor ? initial : undefined, expectedCycle),
                headers: { 'X-WV-Index-Query': vendorQuery(filters) },
                replace: true,
                preserveState: true,
                preserveScroll: true,
                onCancelToken: (token) => {
                    cancel.current = () => token.cancel();
                },
                onSuccess: () => {
                    if (isCurrent()) {
                        toast.success('Vendor berhasil disimpan.');
                        complete();
                    }
                },
                onError: (next) => {
                    if (isCurrent()) setErrors(next);
                },
                onNetworkError: uncertain,
                onHttpException: uncertain,
                onCancel: uncertain,
                onFinish: () => {
                    pendingRef.current = false;
                    if (isCurrent()) setPending(false);
                },
            },
        );
    };
    const fieldError = (name: string) =>
        errors[name] ? (
            <p className="mt-1 text-sm text-red-500" role="alert">
                {errors[name]}
            </p>
        ) : null;
    return (
        <form
            className="h-[calc(100vh-150px)] space-y-4 overflow-y-auto p-4"
            onSubmit={submit}
        >
            <fieldset
                disabled={pending || !editable || ambiguous}
                className="space-y-4"
            >
                <div>
                    <label
                        htmlFor="vendor_name"
                        className="mb-1 block text-sm font-medium"
                    >
                        Vendor Name <span className="text-red-500">*</span>
                    </label>
                    <Input
                        id="vendor_name"
                        name="vendor_name"
                        value={draft.vendor_name}
                        maxLength={255}
                        onChange={(e) => change('vendor_name', e.target.value)}
                        placeholder="Masukkan nama vendor"
                    />
                    {fieldError('vendor_name')}
                </div>
                <div>
                    <CategoryControl
                        id="vendor_category"
                        categories={categories}
                        value={draft.category}
                        onSelect={(value) => change('category', value)}
                        canCreate={permissions.create_custom_category}
                        disabled={pending || !editable || ambiguous}
                        newCategory={categoryName}
                        setNewCategory={setCategoryName}
                        draftCategory={draft.custom_category_name}
                        setDraftCategory={(name) =>
                            change('custom_category_name', name)
                        }
                        {...{
                            isSelectOpen,
                            setIsSelectOpen,
                            editCategory,
                            setEditCategory,
                            editTarget,
                            setEditTarget,
                            addCategory,
                            categoryMutation,
                            categoryError,
                        }}
                    />
                    {fieldError('budget_category_id')}
                    {fieldError('custom_category_name')}
                </div>
                {(
                    [
                        ['email', 'Email', 'Masukkan email'],
                        [
                            'contact_person',
                            'Contact Person',
                            'Masukkan nama contact person',
                        ],
                        [
                            'phone_number',
                            'Phone Number',
                            'Masukkan nomor telepon',
                        ],
                    ] as const
                ).map(([key, label, placeholder]) => (
                    <div key={key}>
                        <label
                            htmlFor={key}
                            className="mb-1 block text-sm font-medium"
                        >
                            {label}
                        </label>
                        <Input
                            id={key}
                            name={key}
                            type={key === 'email' ? 'email' : 'text'}
                            maxLength={255}
                            value={draft[key]}
                            onChange={(e) => change(key, e.target.value)}
                            placeholder={placeholder}
                        />
                        {fieldError(key)}
                    </div>
                ))}
                {(
                    [
                        [
                            'booking_status',
                            'Booking Status',
                            vendorBookingLabels,
                        ],
                        ['priority', 'Priority', vendorPriorityLabels],
                    ] as const
                ).map(([key, label, labels]) => (
                    <div key={key}>
                        <label
                            htmlFor={key}
                            className="mb-1 block text-sm font-medium"
                        >
                            {label}
                        </label>
                        <Select
                            value={draft[key]}
                            onValueChange={(value) => {
                                if (value) change(key, value);
                            }}
                        >
                            <SelectTrigger
                                id={key}
                                className="hover:border-accent w-full cursor-pointer capitalize"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {Object.entries(labels).map(([value, text]) => (
                                    <SelectItem key={value} value={value}>
                                        {text}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {fieldError(key)}
                    </div>
                ))}
                <div>
                    <label
                        htmlFor="agreed_price"
                        className="mb-1 block text-sm font-medium"
                    >
                        Agreed Price
                    </label>
                    <Input
                        id="agreed_price"
                        name="agreed_price"
                        inputMode="numeric"
                        value={draft.agreed_price}
                        onChange={(e) => change('agreed_price', e.target.value)}
                        placeholder="Masukkan harga kesepakatan"
                    />
                    {fieldError('agreed_price')}
                </div>
                <div>
                    <label
                        htmlFor="notes"
                        className="mb-1 block text-sm font-medium"
                    >
                        Notes
                    </label>
                    <Input
                        id="notes"
                        name="notes"
                        maxLength={10000}
                        value={draft.notes}
                        onChange={(e) => change('notes', e.target.value)}
                        placeholder="Masukkan notes untuk vendor yang ingin anda masukkan"
                    />
                    {fieldError('notes')}
                </div>
            </fieldset>
            {Object.entries(errors)
                .filter(
                    ([key]) =>
                        !Object.keys(draft).includes(key) &&
                        !['budget_category_id'].includes(key),
                )
                .map(([key, message]) => (
                    <p key={key} role="alert" className="text-sm text-red-500">
                        {message}
                    </p>
                ))}
            {!editable && (
                <p role="alert">
                    Vendor atau izin telah berubah. Tutup drawer dan muat ulang
                    daftar.
                </p>
            )}
            {ambiguous && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        router.reload({
                            onSuccess: () => {
                                if (categoryCurrent() && categoryAmbiguous) {
                                    setAmbiguous(false);
                                    setCategoryAmbiguous(false);
                                    setEditTarget(null);
                                    setCategoryError(
                                        'Daftar kategori diperbarui. Periksa hasil perubahan sebelum melanjutkan.',
                                    );
                                }
                            },
                        })
                    }
                >
                    Periksa daftar terbaru
                </Button>
            )}
            <div className="flex flex-col justify-start gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    className="hover:text-accent"
                >
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={pending || !editable || ambiguous}
                >
                    {pending ? 'Menyimpan...' : 'Submit'}
                </Button>
            </div>
        </form>
    );
}
