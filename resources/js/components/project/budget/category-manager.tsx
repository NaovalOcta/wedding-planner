import { useForm } from '@inertiajs/react';
import type { Page } from '@inertiajs/core';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    collectGeneralErrors,
    validationMessage,
} from '@/lib/budget-management';
import { destroy, update } from '@/routes/weddings/budget-categories';
import type {
    BudgetCategoryDto,
    PendingMutationRef,
} from '@/types/project/budget';

type Props = {
    weddingId: number;
    availableCategories: BudgetCategoryDto[];
    close: () => void;
    dismiss: () => void;
    pendingRef: PendingMutationRef;
};
export default function CategoryManager({
    weddingId,
    availableCategories,
    close,
    dismiss,
    pendingRef,
}: Props) {
    const rename = useForm<{ name: string }>({ name: '' });
    const deletion = useForm<Record<string, never>>({});
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [generalErrors, setGeneralErrors] = useState<Record<string, string>>(
        {},
    );
    const mounted = useRef(false);
    const needsErrorFocus = useRef(false);
    const root = useRef<HTMLDivElement>(null);
    const processing = rename.processing || deletion.processing;
    const selected = availableCategories.find(
        (category) => category.id === selectedId,
    );
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useEffect(() => {
        if (
            needsErrorFocus.current &&
            !processing &&
            (rename.errors.name || Object.keys(generalErrors).length > 0)
        ) {
            (
                root.current?.querySelector<HTMLElement>(
                    '[aria-invalid="true"]',
                ) ?? root.current?.querySelector<HTMLElement>('[role="alert"]')
            )?.focus();
            needsErrorFocus.current = false;
        }
    }, [processing, rename.errors, generalErrors]);
    const mutate = (category: BudgetCategoryDto, removing: boolean) => {
        if (
            pendingRef.current ||
            processing ||
            !(removing
                ? category.permissions.delete
                : category.permissions.update)
        ) {
            return;
        }
        if (
            removing &&
            !window.confirm(
                `Hapus kategori “${category.name}” yang tidak digunakan?`,
            )
        ) {
            return;
        }
        rename.clearErrors();
        setGeneralErrors({});
        if (
            !removing &&
            (!rename.data.name.trim() ||
                Array.from(rename.data.name.trim()).length > 255 ||
                !/[\p{L}\p{N}]/u.test(rename.data.name))
        ) {
            needsErrorFocus.current = true;
            rename.setError(
                'name',
                'Isi nama kategori dengan huruf atau angka, maksimal 255 karakter.',
            );
            return;
        }
        const callbacks = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                pendingRef.current = true;
            },
            onError: (errors: Record<string, unknown>) => {
                if (mounted.current) {
                    needsErrorFocus.current = true;
                    setGeneralErrors(
                        collectGeneralErrors(errors, removing ? [] : ['name']),
                    );
                }
            },
            onCancel: () => {
                pendingRef.current = false;
            },
            onFinish: () => {
                pendingRef.current = false;
                rename.transform(() => ({}));
                deletion.transform(() => ({}));
            },
            onSuccess: (page: Page) => {
                if (
                    page.component === 'budgets/index' &&
                    page.props.weddingId === weddingId
                ) {
                    toast.success(
                        removing
                            ? 'Kategori berhasil dihapus.'
                            : 'Kategori berhasil diperbarui.',
                    );
                    close();
                }
            },
        };
        pendingRef.current = true;
        try {
            if (removing) {
                deletion.transform(() => ({}));
                deletion.submit(
                    destroy({
                        wedding: weddingId,
                        budget_category: category.id,
                    }),
                    callbacks,
                );
            } else {
                rename.transform(() => ({ name: rename.data.name }));
                rename.submit(
                    update.patch({
                        wedding: weddingId,
                        budget_category: category.id,
                    }),
                    callbacks,
                );
            }
        } catch (error) {
            pendingRef.current = false;
            rename.transform(() => ({}));
            deletion.transform(() => ({}));
            throw error;
        }
    };
    return (
        <div ref={root} className="space-y-5 p-6">
            {Object.keys(generalErrors).length > 0 && (
                <div
                    role="alert"
                    tabIndex={-1}
                    className="border-destructive rounded-md border p-3"
                >
                    {Object.entries(generalErrors).map(([key, message]) => (
                        <InputError key={key} message={`${key}: ${message}`} />
                    ))}
                </div>
            )}
            <p className="text-muted-foreground text-sm">
                Kategori khusus baru dibuat melalui formulir Budget. Kategori
                global tidak dapat diubah.
            </p>
            {availableCategories.length === 0 && <p>Belum ada kategori.</p>}
            <ul className="divide-y rounded-md border">
                {availableCategories.map((category) => (
                    <li key={category.id} className="space-y-3 p-3">
                        <div>
                            <p className="font-medium wrap-anywhere">
                                {category.name}{' '}
                                {category.is_predefined && (
                                    <span className="text-muted-foreground text-xs">
                                        (Global)
                                    </span>
                                )}
                            </p>
                            <p className="text-muted-foreground text-xs">
                                {category.budgets_count} Budget ·{' '}
                                {category.expenses_count} pengeluaran
                            </p>
                        </div>
                        <div className="flex gap-2">
                            {category.permissions.update && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => {
                                        setSelectedId(category.id);
                                        rename.setData('name', category.name);
                                        rename.clearErrors();
                                    }}
                                >
                                    Ubah nama {category.name}
                                </Button>
                            )}
                            {category.permissions.delete && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => mutate(category, true)}
                                >
                                    Hapus {category.name}
                                </Button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
            {selected?.permissions.update && (
                <form
                    className="space-y-3"
                    noValidate
                    onSubmit={(event) => {
                        event.preventDefault();
                        mutate(selected, false);
                    }}
                >
                    <Label htmlFor="category-name">Nama kategori</Label>
                    <Input
                        id="category-name"
                        name="name"
                        value={rename.data.name}
                        disabled={processing}
                        aria-invalid={!!rename.errors.name}
                        aria-describedby={
                            rename.errors.name
                                ? 'category-name-error'
                                : undefined
                        }
                        onChange={(event) => {
                            rename.setData('name', event.target.value);
                            rename.clearErrors('name');
                        }}
                    />
                    <InputError
                        id="category-name-error"
                        message={validationMessage(rename.errors.name)}
                    />
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan nama kategori'}
                    </Button>
                </form>
            )}
            <Button variant="outline" disabled={processing} onClick={dismiss}>
                Batal
            </Button>
        </div>
    );
}
