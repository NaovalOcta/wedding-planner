import { useChecklistTasks } from '../context';
import { displayDate, statusLabel } from '@/lib/checklist-task';
import { Fragment } from 'react';
import { Button } from '@/components/ui/button';
import {
    SingleTaskTableContentProps,
    TaskTableContentProps,
} from '@/types/project/table-content';
import { Pencil, Trash2Icon } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { TaskRead } from '@/types/project/task';
import TaskForm from '@/components/project/checklist/task/task-form';

export default function TaskTableContent({
    tasks,
    selectedIds,
    toggleSelect,
}: TaskTableContentProps) {
    // Used as global state to open drawer for all components
    const { open } = useDrawerForm();
    const ctm = useChecklistTasks();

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

    const handleDelete = (id: string) => {
        const record = tasks.find((t) => t.id === id);
        if (record?.permissions.delete) ctm.remove('task', record.urls.destroy);
    };

    // Handle Edit Task Form with Drawer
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

    const tableTaskContent = ({
        task,
        selectedIds,
        toggleSelect,
    }: SingleTaskTableContentProps) => {
        return (
            <Fragment key={task.id}>
                {/* Baris Task */}
                <tr
                    key={task.id}
                    className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors`}
                >
                    <td className="w-15 px-5 py-3.5 font-semibold">
                        <Input
                            type="checkbox"
                            aria-label="Pilih item"
                            className="accent-primary h-4 max-w-4 cursor-pointer"
                            disabled={
                                !ctm.page.permissions.bulkDeleteTasks ||
                                ctm.pending
                            }
                            checked={selectedIds.includes(task.id)}
                            onChange={() => toggleSelect(task.id)}
                        />
                    </td>
                    {/* Nama task */}
                    <td className="group max-w-45 cursor-pointer truncate px-5 py-4 font-semibold whitespace-nowrap">
                        <div className="flex flex-row items-center justify-between gap-5">
                            <div className="flex items-center gap-1">
                                {/* Title & Amount of Task */}
                                <div className="item-start flex flex-col">
                                    {task.title}
                                </div>
                            </div>
                            <div className="flex flex-row gap-2">
                                {/* Edit Button */}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="hover:text-accent text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible focus-visible:visible [@media(hover:none)]:visible"
                                    disabled={
                                        !task.permissions.update || ctm.pending
                                    }
                                    onClick={() => handleEditTaskForm(task)}
                                    title="Edit Task"
                                >
                                    <Pencil className="size-4.5" />
                                </Button>
                                {/* Delete Button */}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible hover:text-red-500 focus-visible:visible [@media(hover:none)]:visible"
                                    disabled={
                                        !task.permissions.delete || ctm.pending
                                    }
                                    onClick={() => handleDelete(task.id)}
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
                            {getPriorityColor(task.priority || 'low')}
                            {task.priority || '━'}
                        </span>
                    </td>

                    {/* Tanggal Dibuat */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>
                                {task.created_at
                                    ? handleDateFormat(task.created_at)
                                    : '━'}
                            </span>
                        </div>
                    </td>

                    {/* Tanggal Deadline */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>
                                {task.due_date
                                    ? handleDateFormat(task.due_date)
                                    : '━'}
                            </span>
                        </div>
                    </td>

                    {/* Tanggal Diselesaikan */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>
                                {task.completed_at
                                    ? handleDateFormat(task.completed_at)
                                    : '━'}
                            </span>
                        </div>
                    </td>
                </tr>
            </Fragment>
        );
    };

    return (
        <>
            {tasks.length > 0 ? (
                tasks.map((task) => {
                    return tableTaskContent({
                        task,
                        selectedIds,
                        toggleSelect,
                    });
                })
            ) : (
                <tr>
                    <td
                        colSpan={8}
                        className="text-muted-foreground px-5 py-8 text-center"
                    >
                        Tidak ada data Task.
                    </td>
                </tr>
            )}
        </>
    );
}
