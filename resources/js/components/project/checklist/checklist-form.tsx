import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { store, update } from '@/routes/weddings/checklists';
import type { ChecklistItem } from '@/types/project/checklist';

type Props = {
    close: () => void;
    complete?: () => void;
    weddingId: number;
    checklist?: ChecklistItem;
};
export default function ChecklistForm({
    close,
    complete = close,
    weddingId,
    checklist,
}: Props) {
    const page = usePage();
    const { registerGuard } = useDrawerForm();
    const form = useForm({
        title: checklist?.title ?? '',
        description: checklist?.description ?? '',
    });
    const guard = useRef({ dirty: false, pending: false });
    guard.current = { dirty: form.isDirty, pending: form.processing };
    useEffect(() => registerGuard(() => guard.current), [registerGuard]);
    return (
        <form
            className="space-y-4 p-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (form.processing) {
                    return;
                }
                guard.current.pending = true;
                form.submit(
                    checklist
                        ? update({
                              wedding: weddingId,
                              checklist: checklist.id,
                          })
                        : store(weddingId),
                    {
                        preserveScroll: true,
                        headers:
                            page.component === 'checklists/index'
                                ? { 'X-CTM-Origin': 'checklists.index' }
                                : {},
                        onSuccess: () => {
                            toast.success('Checklist berhasil disimpan.');
                            complete();
                        },
                        onError: () =>
                            toast.error(
                                'Checklist belum tersimpan. Periksa formulir.',
                            ),
                        onFinish: () => {
                            guard.current.pending = false;
                        },
                    },
                );
            }}
        >
            <div>
                <label
                    htmlFor="checklist-title"
                    className="mb-1 block text-sm font-medium"
                >
                    Title <span className="text-red-500">*</span>
                </label>
                <Input
                    id="checklist-title"
                    className="h-11 rounded-lg"
                    name="title"
                    required
                    maxLength={255}
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    placeholder="Masukkan judul Checlist"
                    aria-invalid={!!form.errors.title}
                />
                <InputError message={form.errors.title} />
            </div>
            <div>
                <label
                    htmlFor="checklist-description"
                    className="mb-1 block text-sm font-medium"
                >
                    Description
                </label>
                <Input
                    id="checklist-description"
                    className="h-11 rounded-lg"
                    name="description"
                    required
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                    placeholder="Masukkan Deskripsi singkat untuk Checklist"
                    aria-invalid={!!form.errors.description}
                />
                <InputError message={form.errors.description} />
            </div>
            <div className="flex flex-col gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    disabled={form.processing}
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : 'Submit'}
                </Button>
            </div>
        </form>
    );
}
