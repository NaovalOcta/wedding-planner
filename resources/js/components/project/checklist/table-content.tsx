import { Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import ChecklistForm from './checklist-form';
import DeleteButton from './delete-button';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { checklistProgress, timestamp } from '@/lib/checklist-task';
import { destroy, show } from '@/routes/weddings/checklists';
import type { ChecklistItem } from '@/types/project/checklist';

type Props = {
    checklists: ChecklistItem[];
    weddingId: number;
    canSelect: boolean;
    selectedIds: number[];
    toggleSelect: (id: number) => void;
};
export default function TableContent({
    checklists,
    weddingId,
    canSelect,
    selectedIds,
    toggleSelect,
}: Props) {
    const { open } = useDrawerForm();
    if (!checklists.length) {
        return (
            <tr>
                <td
                    colSpan={canSelect ? 7 : 6}
                    className="text-muted-foreground px-5 py-8 text-center"
                >
                    Tidak ada data checklist.
                </td>
            </tr>
        );
    }
    return checklists.map((checklist) => (
        <tr
            key={checklist.id}
            className="divide-border hover:bg-muted/30 divide-x text-xs transition-colors"
        >
            {canSelect && (
                <td className="px-5 py-4">
                    <input
                        type="checkbox"
                        aria-label={`Pilih Checklist ${checklist.title}`}
                        disabled={
                            !checklist.permissions?.delete ||
                            (selectedIds.length >= 100 &&
                                !selectedIds.includes(checklist.id))
                        }
                        checked={selectedIds.includes(checklist.id)}
                        onChange={() => toggleSelect(checklist.id)}
                    />
                </td>
            )}
            <td className="min-w-64 px-5 py-4 font-semibold">
                <Link
                    href={show({ wedding: weddingId, checklist: checklist.id })}
                    className="hover:text-accent"
                >
                    {checklist.title}
                </Link>
            </td>
            <td className="text-muted-foreground max-w-80 px-5 py-4 break-words">
                {checklist.description}
            </td>
            <td className="px-5 py-4">
                <Link
                    className="hover:text-accent"
                    href={show({ wedding: weddingId, checklist: checklist.id })}
                >
                    {checklistProgress(
                        checklist.completed_tasks_count,
                        checklist.tasks_count,
                    )}
                </Link>
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {timestamp(checklist.created_at)}
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {timestamp(checklist.updated_at)}
            </td>
            <td className="px-5 py-4">
                <div className="flex gap-2">
                    {checklist.permissions?.update && (
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={`Edit Checklist ${checklist.title}`}
                            onClick={() =>
                                open({
                                    title: 'Edit Checklist',
                                    render: ({ close }) => (
                                        <ChecklistForm
                                            close={close}
                                            weddingId={weddingId}
                                            checklist={checklist}
                                        />
                                    ),
                                })
                            }
                        >
                            <Pencil className="size-4" />
                        </Button>
                    )}
                    {checklist.permissions?.delete && (
                        <DeleteButton
                            action={destroy({
                                wedding: weddingId,
                                checklist: checklist.id,
                            })}
                            label={`Hapus Checklist ${checklist.title}`}
                            confirmation={`Hapus Checklist “${checklist.title}” beserta seluruh Task yang masih terkait saat penghapusan?`}
                        />
                    )}
                    {!checklist.permissions?.update &&
                        !checklist.permissions?.delete && (
                            <span className="text-muted-foreground">
                                Read-only
                            </span>
                        )}
                </div>
            </td>
        </tr>
    ));
}
