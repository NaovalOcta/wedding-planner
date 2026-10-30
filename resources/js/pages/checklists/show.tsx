import { Head, Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import ChecklistForm from '@/components/project/checklist/checklist-form';
import DeleteButton from '@/components/project/checklist/delete-button';
import { Button } from '@/components/ui/button';
import { checklistProgress } from '@/lib/checklist-task';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import ManageTask from '@/pages/project/checklist/task-manage';
import { destroy, index } from '@/routes/weddings/checklists';
import type { ChecklistItem } from '@/types/project/checklist';
import type {
    ChecklistChoice,
    ResourcePermissions,
    TaskItem,
    WeddingContext,
} from '@/types/project/checklist-task';

type Props = {
    wedding: WeddingContext;
    checklist: ChecklistItem;
    tasks: TaskItem[];
    checklists: ChecklistChoice[];
    permissions: ResourcePermissions & {
        createTask: boolean;
        bulkDeleteTasks: boolean;
    };
};
export default function ShowChecklist({
    wedding,
    checklist,
    tasks,
    checklists,
    permissions,
}: Props) {
    const { open } = useDrawerForm();
    return (
        <>
            <Head title={checklist.title} />
            <section className="border-border bg-card mx-5 mt-5 space-y-4 rounded-md border p-5 sm:mx-10 sm:mt-10">
                <Link
                    href={index(wedding.id)}
                    className="text-muted-foreground hover:text-accent"
                >
                    ← Semua Checklist
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {checklist.title}
                        </h1>
                        <p className="text-muted-foreground">
                            {checklist.description}
                        </p>
                        <p className="text-sm">
                            {checklistProgress(
                                checklist.completed_tasks_count,
                                checklist.tasks_count,
                            )}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {permissions.update && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    open({
                                        appearance: 'ctm',
                                        title: 'Edit Checklist',
                                        render: ({ close, complete }) => (
                                            <ChecklistForm
                                                close={close}
                                                complete={complete}
                                                weddingId={wedding.id}
                                                checklist={checklist}
                                            />
                                        ),
                                    })
                                }
                            >
                                <Pencil className="size-4" />
                                Edit Checklist
                            </Button>
                        )}
                        {permissions.delete && (
                            <DeleteButton
                                action={destroy({
                                    wedding: wedding.id,
                                    checklist: checklist.id,
                                })}
                                label="Hapus Checklist"
                                confirmation={`Hapus Checklist “${checklist.title}” beserta seluruh Task yang masih terkait saat penghapusan?`}
                            />
                        )}
                    </div>
                </div>
            </section>
            <ManageTask
                wedding={wedding}
                tasks={tasks}
                checklists={checklists}
                checklistId={checklist.id}
                permissions={{
                    create: permissions.createTask,
                    bulkDelete: permissions.bulkDeleteTasks,
                }}
            />
        </>
    );
}
