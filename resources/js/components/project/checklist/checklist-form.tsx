import { useForm } from '@inertiajs/react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store, update } from '@/routes/weddings/checklists';
import type { ChecklistItem } from '@/types/project/checklist';

type Props = {
    close: () => void;
    weddingId: number;
    checklist?: ChecklistItem;
};
export default function ChecklistForm({ close, weddingId, checklist }: Props) {
    const form = useForm({
        title: checklist?.title ?? '',
        description: checklist?.description ?? '',
    });
    return (
        <form
            className="space-y-4 p-6"
            onSubmit={(event) => {
                event.preventDefault();
                if (form.processing) {
                    return;
                }
                form.submit(
                    checklist
                        ? update({
                              wedding: weddingId,
                              checklist: checklist.id,
                          })
                        : store(weddingId),
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            toast.success('Checklist berhasil disimpan.');
                            close();
                        },
                        onError: () =>
                            toast.error(
                                'Checklist belum tersimpan. Periksa formulir.',
                            ),
                    },
                );
            }}
        >
            <div>
                <label
                    htmlFor="checklist-title"
                    className="mb-1 block text-sm font-medium"
                >
                    Title
                </label>
                <Input
                    id="checklist-title"
                    name="title"
                    required
                    maxLength={255}
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    placeholder="Masukkan judul checklist"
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
                    name="description"
                    required
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                    placeholder="Masukkan deskripsi checklist"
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
