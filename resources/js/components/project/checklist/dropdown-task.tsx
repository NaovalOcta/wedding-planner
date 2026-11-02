import { useChecklistTasks } from './context';
import { displayDate, statusLabel } from '@/lib/checklist-task';
import { Button } from '@/components/ui/button';
import TaskForm from '@/components/project/checklist/task/task-form';
import { TaskRead } from '@/types/project/task';
import { TaskTableContentProps } from '@/types/project/table-content';
import { Pencil, Trash2Icon } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { Input } from '@/components/ui/input';
import { Fragment } from 'react/jsx-runtime';

export default function DropdownTask({
    selectedIds,
    toggleSelect,
    tasks,
}: TaskTableContentProps) {
    // Used as global state to open drawer for all components
    const { open } = useDrawerForm();
    const ctm = useChecklistTasks();

    const getPriorityColor = (status: string) => {
        switch (status) {
            case 'high':
                return (
                    <i className="fa-solid fa-angles-up fa-fw text-red-500"></i>
                );
            case 'medium':
                return (
                    <i className="fa-solid fa-chevron-up fa-fw text-orange-400"></i>
                );
            case 'low':
            default:
                return (
                    <i className="fa-solid fa-chevron-down fa-fw text-blue-400"></i>
                );
        }
    };

    const getStatusColor = (status: string) => {
        switch (status) {
            case 'todo':
                return 'bg-card-tag-todo';
            case 'completed':
                return 'bg-card-tag-completed';
            case 'cancelled':
                return 'bg-card-tag-canceled';
            case 'in_progress':
            default:
                return 'bg-card-tag-in-progress';
        }
    };

    const handleDelete = (id: string) => {
        const record = tasks.find((t) => t.id === id);
        if (record?.permissions.delete) ctm.remove('task', record.urls.destroy);
    };

    // Handle Open Task Form with Drawer
    const handleEditTaskForm = (task: TaskRead): void => {
        if (ctm.pending || !task.permissions.update) return;
        open<TaskRead>({
            title: task.title,
            description: task.description ?? '━',
            guarded: true,
            render: (drawer) => (
                <TaskForm
                    close={drawer.close}
                    drawer={drawer}
                    ctm={ctm}
                    task={task}
                />
            ),
        });
    };

    /**
     * Format Date to Indonesia Date format
     * Example: 09 Jan 2026
     */
    const handleDateFormat = displayDate;

    return (
        <>
            {/* Dropdown Task */}
            {tasks.length > 0 ? (
                <>
                    {tasks.map((task) => (
                        <Fragment key={task.id}>
                            {/* Checklist Row */}
                            <tr
                                key={task.id}
                                className="divide-border border-primary/40 divide-x border-l-2 bg-stone-200/60 text-xs"
                            >
                                {/* Empty Checkbox */}
                                <td className="w-15 px-5 py-3.5 font-semibold">
                                    <Input
                                        type="checkbox"
                                        aria-label="Pilih item"
                                        className="accent-primary h-4 max-w-4 cursor-pointer"
                                        disabled={
                                            !ctm.page.permissions
                                                .bulkDeleteTasks || ctm.pending
                                        }
                                        checked={selectedIds.includes(task.id)}
                                        onChange={() => toggleSelect(task.id)}
                                    />
                                </td>
                                {/* Title */}
                                <td className="group max-w-45 cursor-pointer truncate px-5 py-4 pl-15 font-semibold whitespace-nowrap text-black">
                                    <div className="flex flex-row items-center justify-between gap-5">
                                        <span className="">
                                            {task.title || '━'}
                                        </span>
                                        <div className="space-x-2">
                                            {/* Edit Button */}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="hover:text-accent text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible focus-visible:visible [@media(hover:none)]:visible"
                                                title="Edit Task"
                                                disabled={
                                                    !task.permissions.update ||
                                                    ctm.pending
                                                }
                                                onClick={() =>
                                                    handleEditTaskForm(task)
                                                }
                                            >
                                                <span>
                                                    <Pencil className="size-4.5" />
                                                </span>
                                            </Button>
                                            {/* Delete Button */}
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible hover:text-red-500 focus-visible:visible [@media(hover:none)]:visible"
                                                disabled={
                                                    !task.permissions.delete ||
                                                    ctm.pending
                                                }
                                                onClick={() =>
                                                    handleDelete(task.id)
                                                }
                                                title="Hapus Task"
                                            >
                                                <Trash2Icon className="size-4.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </td>
                                {/* Deskripsi */}
                                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                                    {task.description || '━'}
                                </td>

                                {/* Status */}
                                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                                    <div
                                        className={`flex items-center justify-center gap-2 rounded-sm py-0.5 text-white capitalize ${getStatusColor(task.status || 'todo')}`}
                                    >
                                        {statusLabel(task.status)}
                                    </div>
                                </td>

                                {/* Priority */}
                                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                                    <span
                                        className={`text-foreground flex items-center justify-start gap-2 py-0.5 capitalize`}
                                    >
                                        {getPriorityColor(
                                            task.priority || 'low',
                                        )}
                                        {task.priority || '━'}
                                    </span>
                                </td>

                                {/* Created Date */}
                                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                    <div className="flex items-center gap-2">
                                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                                        <span>
                                            {task.created_at
                                                ? handleDateFormat(
                                                      task.created_at,
                                                  )
                                                : '━'}
                                        </span>
                                    </div>
                                </td>

                                {/* Due Date */}
                                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                    <div className="flex items-center gap-2">
                                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                                        <span>
                                            {task.due_date
                                                ? handleDateFormat(
                                                      task.due_date,
                                                  )
                                                : '━'}
                                        </span>
                                    </div>
                                </td>

                                {/* Completed Date */}
                                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                    <div className="flex items-center gap-2">
                                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                                        <span>
                                            {task.completed_at
                                                ? handleDateFormat(
                                                      task.completed_at,
                                                  )
                                                : '━'}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </Fragment>
                    ))}
                </>
            ) : (
                <tr>
                    <td
                        colSpan={8}
                        className="border-border rounded-lg border border-dashed py-8 text-center"
                    >
                        <p className="text-muted-foreground text-sm">
                            Belum ada task pada checklist ini.
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Tambahkan task untuk mulai menyusun pekerjaan.
                        </p>
                    </td>
                </tr>
            )}
        </>
    );
}
