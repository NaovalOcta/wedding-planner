import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import DeleteButton from '@/components/project/checklist/delete-button';
import TaskForm from '@/components/project/checklist/task/task-form';
import TaskTable from '@/components/project/checklist/task/table';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { index, destroy } from '@/routes/weddings/tasks';
import type {
    ChecklistChoice,
    ResourcePermissions,
    TaskItem,
    WeddingContext,
} from '@/types/project/checklist-task';

type Props = {
    wedding: WeddingContext;
    task: TaskItem;
    checklists: ChecklistChoice[];
    permissions: ResourcePermissions;
};
export default function ShowTask({
    wedding,
    task,
    checklists,
    permissions,
}: Props) {
    const { open } = useDrawerForm();
    return (
        <>
            <Head title={task.title} />
            <div className="m-5 space-y-5 sm:m-10">
                <Link
                    className="text-muted-foreground hover:text-accent"
                    href={index(wedding.id)}
                >
                    ← Semua Task
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-3xl font-semibold">{task.title}</h1>
                    <div className="flex gap-2">
                        {permissions.update && (
                            <Button
                                onClick={() =>
                                    open({
                                        appearance: 'ctm',
                                        title: 'Edit Task',
                                        render: ({ close, complete }) => (
                                            <TaskForm
                                                close={close}
                                                complete={complete}
                                                weddingId={wedding.id}
                                                checklists={checklists}
                                                task={task}
                                            />
                                        ),
                                    })
                                }
                            >
                                <Pencil className="size-4" />
                                Edit Task
                            </Button>
                        )}
                        {permissions.delete && (
                            <DeleteButton
                                action={destroy({
                                    wedding: wedding.id,
                                    task: task.id,
                                })}
                                label="Hapus Task"
                                confirmation={`Hapus Task “${task.title}”?`}
                            />
                        )}
                    </div>
                </div>
                <TaskTable
                    tasks={[{ ...task, permissions }]}
                    checklists={checklists}
                    weddingId={wedding.id}
                />
            </div>
        </>
    );
}
