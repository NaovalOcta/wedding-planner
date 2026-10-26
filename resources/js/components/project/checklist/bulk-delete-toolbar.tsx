import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { RouteDefinition } from '@/wayfinder';

type Props = {
    ids: number[];
    action: RouteDefinition<'delete'>;
    resource: 'Checklist' | 'Task';
    onDeleted: () => void;
};
export default function BulkDeleteToolbar({
    ids,
    action,
    resource,
    onDeleted,
}: Props) {
    const form = useForm<{ ids: number[] }>({ ids: [] });
    if (!ids.length) {
        return null;
    }
    return (
        <div className="border-border bg-card flex flex-wrap items-center justify-between gap-3 rounded-md border p-3">
            <span className="text-sm">
                {ids.length} {resource} dipilih (maksimal 100)
            </span>
            <Button
                variant="outline"
                disabled={form.processing || ids.length > 100}
                onClick={() => {
                    const impact =
                        resource === 'Checklist'
                            ? ' beserta seluruh Task yang masih terkait saat penghapusan'
                            : '';
                    if (
                        form.processing ||
                        !window.confirm(
                            `Hapus ${ids.length} ${resource}${impact}?`,
                        )
                    ) {
                        return;
                    }
                    form.transform(() => ({ ids }));
                    form.submit(action, {
                        preserveScroll: true,
                        onSuccess: () => {
                            onDeleted();
                            toast.success('Data terpilih berhasil dihapus.');
                        },
                        onError: () =>
                            toast.error(
                                'Penghapusan dibatalkan. Periksa pilihan dan muat ulang data.',
                            ),
                    });
                }}
            >
                <Trash2 className="size-4" />
                {form.processing
                    ? 'Menghapus...'
                    : `Hapus ${ids.length} ${resource}`}
            </Button>
            <InputError message={Object.values(form.errors).join(' ')} />
        </div>
    );
}
