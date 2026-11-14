import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import CategoryControl from './category-control';
import { TextArea } from '@/components/ui/input-text-area';
import { Button } from '@/components/ui/button';
import { store, update } from '@/actions/App/Http/Controllers/BudgetController';
import {
    update as renameCategory,
    destroy as destroyCategory,
} from '@/actions/App/Http/Controllers/BudgetCategoryController';
import type { BudgetDTO, BudgetPageProps } from '@/types/project/budget';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import { normalizeMoneyInput, categoryMutationTarget } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

export default function BudgetForm({
    budget,
    close,
    complete,
    setGuard,
    protect,
    isCurrent,
}: DrawerControls & { budget?: BudgetDTO }) {
    const {
        weddingId,
        availableCategories: categories,
        permissions,
        budgets,
    } = usePage<BudgetPageProps>().props;
    const expectedCycle = usePlanningCycleVersion();
    const [wedding] = useState(weddingId);
    const editable =
        weddingId === wedding &&
        (budget
            ? budgets.find((row) => row.id === budget.id)?.permissions.update
            : permissions.create_budget);
    const form = useForm({
        name: budget?.name ?? '',
        category: budget?.budget_category.id ?? '',
        estimated_amount: budget?.estimated_amount ?? '',
        notes: budget?.notes ?? '',
    });
    const [isSelectOpen, setIsSelectOpen] = useState(false);
    const [newCategory, setNewCategory] = useState('');
    const [draftCategory, setDraftCategory] = useState('');
    const [editCategory, setEditCategory] = useState('');
    const [editTarget, setEditTarget] = useState<string | null>(null);
    const [categoryPending, setCategoryPending] = useState(false);
    const [categoryError, setCategoryError] = useState('');
    const pendingRef = useRef(false);
    const selected = categories.find(
        (category) => category.id === form.data.category,
    );
    const pending = form.processing || categoryPending;
    const dirty =
        form.isDirty || !!newCategory || !!draftCategory || editTarget !== null;
    const liveGuard = useRef({ dirty, pending });
    liveGuard.current = { dirty, pending };
    useEffect(() => setGuard({ dirty, pending }), [dirty, pending, setGuard]);
    useEffect(
        () =>
            protect(() => {
                if (pendingRef.current || liveGuard.current.pending)
                    return 'pending';
                return liveGuard.current.dirty ? 'dirty' : 'clean';
            }),
        [protect],
    );
    const addCategory = () => {
        const name = newCategory.trim();
        if (!name) return;
        const existing = categories.find((category) => category.name === name);
        form.setData('category', existing?.id ?? '__draft__');
        setDraftCategory(existing ? '' : name);
        setNewCategory('');
        setIsSelectOpen(false);
    };
    const categoryMutation = (deleting: boolean) => {
        const target = categoryMutationTarget(
            categories,
            form.data.category,
            editTarget,
            deleting,
        );
        if (!target || pendingRef.current || !editable) return;
        if (deleting && !window.confirm('Hapus kategori ini?')) return;
        pendingRef.current = true;
        setCategoryPending(true);
        setCategoryError('');
        const args = { wedding, budget_category: target.id };
        router.visit(
            deleting ? withStringRouteIds(destroyCategory.url)(args) : withStringRouteIds(renameCategory.url)(args),
            {
                method: deleting ? 'delete' : 'patch',
                data: deleting ? { expected_cycle: expectedCycle } : { expected_cycle: expectedCycle, name: editCategory },
                preserveState: true,
                preserveScroll: true,
                preserveErrors: true,
                errorBag: 'budgetCategory',
                onSuccess: () => {
                    if (!isCurrent()) return;
                    if (deleting && form.data.category === target.id)
                        form.setData('category', '');
                    setEditTarget(null);
                },
                onError: (errors) => {
                    if (isCurrent())
                        setCategoryError(Object.values(errors).join(' '));
                },
                onNetworkError: () => {
                    if (isCurrent()) {
                        setCategoryError(
                            'Koneksi terputus. Periksa kategori sebelum mencoba lagi.',
                        );
                    }
                    return false;
                },
                onFinish: () => {
                    pendingRef.current = false;
                    if (isCurrent()) setCategoryPending(false);
                },
            },
        );
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!editable || pending || pendingRef.current || !isCurrent()) return;
        const amount = normalizeMoneyInput(form.data.estimated_amount);
        if (amount === null) {
            form.setError(
                'estimated_amount',
                'Masukkan bilangan bulat sampai 999999999999999.',
            );
            return;
        }
        if (!selected && form.data.category !== '__draft__') {
            form.setError('category', 'Pilih kategori.');
            return;
        }
        form.transform((data) => ({
            expected_cycle: expectedCycle,
            name: data.name,
            notes: data.notes || null,
            estimated_amount: amount,
            ...(data.category === budget?.budget_category.id
                ? {}
                : data.category === '__draft__'
                  ? { custom_category_name: draftCategory }
                  : { budget_category_id: data.category }),
        }));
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
        if (budget)
            form.patch(withStringRouteIds(update.url)({ wedding, budget: budget.id }), options);
        else form.post(withStringRouteIds(store.url)({ wedding }), options);
    };
    return (
        <form className="space-y-4 p-4" onSubmit={submit}>
            <fieldset disabled={pending || !editable} className="space-y-4">
                <div>
                    <label
                        htmlFor="name"
                        className="mb-1 block text-sm font-medium"
                    >
                        Budget Name <span className="text-red-500">*</span>
                    </label>
                    <Input
                        id="name"
                        name="name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Masukkan nama budget"
                        required
                    />
                </div>
                <CategoryControl
                    categories={categories}
                    value={form.data.category}
                    onSelect={(value) => form.setData('category', value)}
                    canCreate={permissions.create_custom_category}
                    disabled={pending || !editable}
                    {...{
                        isSelectOpen,
                        setIsSelectOpen,
                        newCategory,
                        setNewCategory,
                        draftCategory,
                        setDraftCategory,
                        editCategory,
                        setEditCategory,
                        editTarget,
                        setEditTarget,
                        addCategory,
                        categoryMutation,
                        categoryError,
                    }}
                />
                <div>
                    <label
                        htmlFor="estimated_amount"
                        className="mb-1 block text-sm font-medium"
                    >
                        Estimated Amount <span className="text-red-500">*</span>
                    </label>
                    <Input
                        id="estimated_amount"
                        name="estimated_amount"
                        type="text"
                        inputMode="numeric"
                        value={form.data.estimated_amount}
                        onChange={(event) =>
                            form.setData('estimated_amount', event.target.value)
                        }
                        placeholder="Masukkan estimasi jumlah"
                        required
                    />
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
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        placeholder="Masukkan catatan untuk budget anda"
                    />
                </div>
            </fieldset>
            {Object.entries(form.errors).map(([key, message]) => (
                <p key={key} role="alert" className="text-destructive text-sm">
                    {message}
                </p>
            ))}
            {!editable && (
                <p role="alert">
                    Akses perubahan Budget tidak tersedia. Muat ulang data.
                </p>
            )}
            <div className="flex flex-col justify-start gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    disabled={pending}
                    className="hover:text-accent"
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={pending || !editable}>
                    Submit
                </Button>
            </div>
        </form>
    );
}
