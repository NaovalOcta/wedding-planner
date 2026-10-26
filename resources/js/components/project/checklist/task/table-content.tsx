import { Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import DeleteButton from '../delete-button';
import TaskForm from './task-form';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { dateOnly, timestamp } from '@/lib/checklist-task';
import { show as showChecklist } from '@/routes/weddings/checklists';
import { destroy, show } from '@/routes/weddings/tasks';
import type { ChecklistChoice, TaskItem } from '@/types/project/checklist-task';

const statusColors = {
    todo: 'bg-card-tag-todo',
    in_progress: 'bg-card-tag-in-progress',
    completed: 'bg-card-tag-completed',
    cancelled: 'bg-card-tag-canceled',
};
type Props = {
    tasks: TaskItem[];
    checklists: ChecklistChoice[];
    weddingId: number;
    canSelect: boolean;
    selectedIds: number[];
    toggleSelect: (id: number) => void;
};
export default function TableContent({
    tasks,
    checklists,
    weddingId,
    canSelect,
    selectedIds,
    toggleSelect,
}: Props) {
    const { open } = useDrawerForm();
    if (!tasks.length) {
        return (
            <tr>
                <td
                    colSpan={canSelect ? 10 : 9}
                    className="text-muted-foreground px-5 py-8 text-center"
                >
                    Tidak ada data Task.
                </td>
            </tr>
        );
    }
    return tasks.map((task) => (
        <tr
            key={task.id}
            className="divide-border hover:bg-muted/30 divide-x text-xs transition-colors"
        >
            {canSelect && (
                <td className="px-5 py-4">
                    <input
                        type="checkbox"
                        aria-label={`Pilih Task ${task.title}`}
                        disabled={
                            !task.permissions?.delete ||
                            (selectedIds.length >= 100 &&
                                !selectedIds.includes(task.id))
                        }
                        checked={selectedIds.includes(task.id)}
                        onChange={() => toggleSelect(task.id)}
                    />
                </td>
            )}
            <td className="min-w-60 px-5 py-4 font-semibold">
                <Link
                    className="hover:text-accent"
                    href={show({ wedding: weddingId, task: task.id })}
                >
                    {task.title}
                </Link>
            </td>
            <td className="text-muted-foreground max-w-80 px-5 py-4 break-words">
                {task.description || '—'}
            </td>
            <td className="px-5 py-4">
                {task.checklist_id === null ? (
                    'Tanpa Checklist'
                ) : (
                    <Link
                        className="hover:text-accent"
                        href={showChecklist({
                            wedding: weddingId,
                            checklist: task.checklist_id,
                        })}
                    >
                        {checklists.find((c) => c.id === task.checklist_id)
                            ?.title ?? 'Checklist'}
                    </Link>
                )}
            </td>
            <td className="px-5 py-4">
                <span
                    className={`inline-block rounded-sm px-2 py-1 whitespace-nowrap text-white capitalize ${statusColors[task.status]}`}
                >
                    {task.status.replace('_', ' ')}
                </span>
            </td>
            <td className="px-5 py-4 capitalize">{task.priority}</td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {timestamp(task.created_at)}
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {dateOnly(task.due_date)}
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {timestamp(task.completed_at)}
            </td>
            <td className="px-5 py-4">
                <div className="flex gap-2">
                    {task.permissions?.update && (
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={`Edit Task ${task.title}`}
                            onClick={() =>
                                open({
                                    title: 'Edit Task',
                                    render: ({ close }) => (
                                        <TaskForm
                                            close={close}
                                            weddingId={weddingId}
                                            task={task}
                                            checklists={checklists}
                                        />
                                    ),
                                })
                            }
                        >
                            <Pencil className="size-4" />
                        </Button>
                    )}
                    {task.permissions?.delete && (
                        <DeleteButton
                            action={destroy({
                                wedding: weddingId,
                                task: task.id,
                            })}
                            label={`Hapus Task ${task.title}`}
                            confirmation={`Hapus Task “${task.title}”?`}
                        />
                    )}
                    {!task.permissions?.update && !task.permissions?.delete && (
                        <span className="text-muted-foreground">Read-only</span>
                    )}
                </div>
            </td>
        </tr>
    ));
}
