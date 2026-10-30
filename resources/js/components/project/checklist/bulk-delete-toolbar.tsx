import { useForm, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { taskOrigin } from '@/lib/checklist-task';
import type { RouteDefinition } from '@/wayfinder';

type Props = {
    ids: number[];
    action: RouteDefinition<'delete'>;
    resource: 'Checklist' | 'Task';
    onDeleted: () => void;
    floating?: boolean;
    onSelectAll?: () => void;
    allSelected?: boolean;
};
export default function BulkDeleteToolbar({
    ids,
    action,
    resource,
    onDeleted,
    floating = false,
    onSelectAll,
    allSelected = false,
}: Props) {
    const form = useForm<{ ids: number[] }>({ ids: [] });
    const page = usePage<{ checklist?: { id: number } }>();
    const origin = taskOrigin(page.component, page.props.checklist?.id);
    if (!ids.length) {
        return null;
    }
    return (
        <div
            className={
                floating
                    ? 'fixed inset-x-0 bottom-0 z-50 flex justify-center'
                    : ''
            }
        >
            <div
                className={
                    floating
                        ? 'border-border bg-primary flex items-center gap-3 rounded-md border-2 p-2'
                        : 'border-border bg-card flex flex-wrap items-center justify-between gap-3 rounded-md border p-3'
                }
            >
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
                            headers: origin ? { 'X-CTM-Origin': origin } : {},
                            onSuccess: () => {
                                onDeleted();
                                toast.success(
                                    'Data terpilih berhasil dihapus.',
                                );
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
                {onSelectAll && (
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={onSelectAll}
                    >
                        {allSelected ? 'Deselect All' : 'Select All'}
                    </Button>
                )}
                <InputError message={Object.values(form.errors).join(' ')} />
            </div>
        </div>
    );
}
