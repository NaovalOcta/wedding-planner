import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronUp,
    ChevronsUp,
    Pencil,
} from 'lucide-react';
import DeleteButton from '../delete-button';
import TaskForm from './task-form';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { dateOnly, jakartaTimestampDate } from '@/lib/checklist-task';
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
    if (!tasks.length)
        return (
            <tr>
                <td
                    colSpan={8}
                    className="text-muted-foreground px-5 py-8 text-center"
                >
                    Tidak ada data Task.
                </td>
            </tr>
        );
    return tasks.map((task) => (
        <tr
            key={task.id}
            className="divide-border hover:bg-muted/30 divide-x text-xs transition-colors"
        >
            <td className="w-15 px-5 py-3.5">
                {canSelect && (
                    <input
                        type="checkbox"
                        className="accent-primary h-4 w-4"
                        aria-label={`Pilih Task ${task.title}`}
                        disabled={!task.permissions?.delete}
                        checked={selectedIds.includes(task.id)}
                        onChange={() => toggleSelect(task.id)}
                    />
                )}
            </td>
            <td className="group max-w-45 px-5 py-4 font-semibold whitespace-nowrap">
                <div className="flex items-center justify-between gap-5">
                    <Link
                        title={task.title}
                        className="hover:text-accent truncate"
                        href={show({ wedding: weddingId, task: task.id })}
                    >
                        {task.title}
                    </Link>
                    <div className="flex gap-2 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 max-md:opacity-100">
                        {task.permissions?.update && (
                            <Button
                                variant="outline"
                                size="sm"
                                aria-label={`Edit Task ${task.title}`}
                                onClick={() =>
                                    open({
                                        appearance: 'ctm',
                                        title: 'Edit Task',
                                        render: ({ close, complete }) => (
                                            <TaskForm
                                                close={close}
                                                complete={complete}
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
                    </div>
                </div>
            </td>
            <td
                title={task.description ?? ''}
                className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
            >
                {task.description || '━'}
            </td>
            <td className="px-5 py-4">
                <span
                    className={`flex justify-center rounded-sm px-2 py-0.5 whitespace-nowrap text-white capitalize ${statusColors[task.status]}`}
                >
                    {task.status === 'cancelled'
                        ? 'canceled'
                        : task.status.replace('_', ' ')}
                </span>
            </td>
            <td className="px-5 py-4 capitalize">
                <span className="flex items-center gap-2">
                    {task.priority === 'high' ? (
                        <ChevronsUp className="size-4 text-red-500" />
                    ) : task.priority === 'medium' ? (
                        <ChevronUp className="size-4 text-orange-400" />
                    ) : (
                        <ChevronDown className="size-4 text-blue-400" />
                    )}
                    {task.priority}
                </span>
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                <span className="flex items-center gap-2">
                    <CalendarDays className="size-4" />
                    {jakartaTimestampDate(task.created_at)}
                </span>
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {task.due_date ? (
                    <span className="flex items-center gap-2">
                        <CalendarDays className="size-4" />
                        {dateOnly(task.due_date)}
                    </span>
                ) : (
                    '━'
                )}
            </td>
            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                {task.completed_at ? (
                    <span className="flex items-center gap-2">
                        <CalendarDays className="size-4" />
                        {jakartaTimestampDate(task.completed_at)}
                    </span>
                ) : (
                    '━'
                )}
            </td>
        </tr>
    ));
}
