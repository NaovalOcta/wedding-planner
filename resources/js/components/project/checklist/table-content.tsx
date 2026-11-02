import { useChecklistTasks } from './context';
import { displayDate, statusLabel } from '@/lib/checklist-task';
import { Button } from '@/components/ui/button';
import { ChecklistRead } from '@/types/project/checklist';
import { Link } from '@inertiajs/react';
import { ChevronRight, CirclePlus, Pencil, Trash2Icon } from 'lucide-react';
import { Fragment } from 'react';
import DropdownTask from './dropdown-task';
import { Input } from '@/components/ui/input';
import ChecklistForm from './checklist-form';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { TaskRead } from '@/types/project/task';
import TaskForm from '@/components/project/checklist/task/task-form';
import { ChecklistTableProps } from '@/types/project/checklist';
import { ChecklistTableContentProps } from '@/types/project/table-content';

export default function TableContent({
    checklists,
    selectedIds,
    toggleSelect,
    selectedTaskIds,
    toggleTaskSelect,
}: ChecklistTableProps) {
    // Used as global state to open drawer for all components
    const { open } = useDrawerForm();
    const ctm = useChecklistTasks();

    // Used to color the tag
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

    const checkChecklistProgress = (checklist: ChecklistRead) =>
        checklist.summary.status;
    const toggleDropdown = (id: string) => {
        const parent = checklists.find((c) => c.id === id);
        if (parent) ctm.toggleExpanded(parent);
    };
    // Used to delete checklist
    const handleDelete = (id: string) => {
        const record = checklists.find((c) => c.id === id);
        if (record?.permissions.delete)
            ctm.remove('checklist', record.urls.destroy);
    };

    // Handle Open Task Form with Drawer
    const handleCreateTaskForm = (checklistId: string): void => {
        if (ctm.pending || !ctm.page.permissions.createTask) return;
        open<TaskRead>({
            title: 'Create New Task',
            description:
                'Silahkan lengkapi data dibawah untuk membuat task baru',
            guarded: true,
            render: (drawer) => (
                <TaskForm
                    close={drawer.close}
                    drawer={drawer}
                    ctm={ctm}
                    checklistId={checklistId}
                />
            ),
        });
    };

    // Handle Open Checklist Form with Drawer
    const handleOpenChecklistForm = (checklist: ChecklistRead): void => {
        if (ctm.pending || !checklist.permissions.update) return;
        open<ChecklistRead>({
            title: checklist.title,
            description: checklist.description ?? '━',
            guarded: true,
            render: (drawer) => (
                <ChecklistForm
                    close={drawer.close}
                    drawer={drawer}
                    ctm={ctm}
                    checklist={checklist}
                />
            ),
        });
    };

    const tableChecklistContent = ({
        checklist,
        isExpanded,
        selectedIds,
        toggleSelect,
        tasks,
    }: ChecklistTableContentProps) => {
        return (
            <Fragment key={checklist.id}>
                <tr
                    key={checklist.id}
                    className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors ${
                        isExpanded ? 'bg-muted/20' : ''
                    }`}
                >
                    <td className="w-15 px-5 py-3.5 font-semibold">
                        <Input
                            type="checkbox"
                            className="accent-primary h-4 max-w-4 cursor-pointer"
                            style={{
                                visibility:
                                    isExpanded &&
                                    ctm.page.permissions.bulkDeleteChecklists
                                        ? 'visible'
                                        : 'hidden',
                            }}
                            disabled={
                                ctm.pending ||
                                !ctm.page.permissions.bulkDeleteChecklists
                            }
                            aria-label={`Pilih Checklist ${checklist.title}`}
                            checked={selectedIds.includes(checklist.id)}
                            onChange={() => toggleSelect(checklist.id)}
                        />
                    </td>
                    {/* Name */}
                    <td
                        className="group max-w-45 cursor-pointer truncate px-5 py-4 font-semibold whitespace-nowrap"
                        title={checklist.title || ''}
                    >
                        <div className="flex flex-row items-center justify-between gap-5">
                            <div className="flex items-center gap-1">
                                {/* Dropdown Button */}
                                <Button
                                    variant="action"
                                    size="icon"
                                    title={
                                        isExpanded
                                            ? 'Tutup daftar task'
                                            : 'Buka daftar task'
                                    }
                                    aria-expanded={isExpanded}
                                    aria-label={
                                        isExpanded
                                            ? 'Tutup daftar Task'
                                            : 'Buka daftar Task'
                                    }
                                    onClick={() => toggleDropdown(checklist.id)}
                                >
                                    <ChevronRight
                                        className={`size-4.5 ${isExpanded ? `rotate-90` : ``} transition-all duration-200`}
                                    />
                                </Button>
                                {/* Title & Amount of Task */}
                                <div className="item-start hover:text-accent flex cursor-pointer flex-col">
                                    <Link
                                        href={checklist.urls.show}
                                        title="Buka Daftar Task"
                                        className="text-left"
                                    >
                                        <div className="flex flex-col">
                                            {checklist.title}
                                            <span className="text-muted-foreground font-normal">
                                                {checklist.tasks_count === 0
                                                    ? 'Belum ada Task'
                                                    : `${checklist.completed_tasks_count}/${checklist.tasks_count} Tasks — ${Math.round((checklist.completed_tasks_count / checklist.tasks_count) * 100)}%`}
                                            </span>
                                        </div>
                                    </Link>
                                </div>
                            </div>
                            <div className="flex flex-row gap-2">
                                {/* Add Task Button */}
                                {ctm.page.permissions.createTask && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible hover:text-emerald-500 focus-visible:visible [@media(hover:none)]:visible"
                                        disabled={
                                            ctm.pending ||
                                            checklist.tasks_count >= 50
                                        }
                                        title={
                                            checklist.tasks_count >= 50
                                                ? 'Checklist sudah berisi 50 Task atau lebih'
                                                : 'Tambahkan Task'
                                        }
                                        onClick={() =>
                                            handleCreateTaskForm(checklist.id)
                                        }
                                    >
                                        <span>
                                            <CirclePlus className="size-4.5" />
                                        </span>
                                    </Button>
                                )}
                                {/* Edit Button */}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="hover:text-accent text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible focus-visible:visible [@media(hover:none)]:visible"
                                    disabled={
                                        !checklist.permissions.update ||
                                        ctm.pending
                                    }
                                    onClick={() =>
                                        handleOpenChecklistForm(checklist)
                                    }
                                    title="Edit Checklist"
                                >
                                    <Pencil className="size-4.5" />
                                </Button>
                                {/* Delete Button */}
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="text-muted-foreground invisible cursor-pointer group-focus-within:visible group-hover:visible hover:text-red-500 focus-visible:visible [@media(hover:none)]:visible"
                                    disabled={
                                        !checklist.permissions.delete ||
                                        ctm.pending
                                    }
                                    onClick={() => handleDelete(checklist.id)}
                                    title="Hapus Checklist"
                                >
                                    <Trash2Icon className="size-4.5" />
                                </Button>
                            </div>
                        </div>
                    </td>

                    {/* Description */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={checklist.description || ''}
                    >
                        {checklist.description || '-'}
                    </td>

                    {/* Status */}
                    <td
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                        title={
                            checklist.tasks_count
                                ? `${checklist.completed_tasks_count}/${checklist.tasks_count} — ${Math.round((checklist.completed_tasks_count / checklist.tasks_count) * 100)}%`
                                : 'Belum ada Task'
                        }
                    >
                        <div
                            className={`flex items-center justify-center gap-2 rounded-sm py-0.5 text-white capitalize ${getStatusColor(checkChecklistProgress(checklist))}`}
                        >
                            {statusLabel(checkChecklistProgress(checklist))}
                        </div>
                    </td>

                    {/* Priority */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        <span className="capitalize">
                            {checklist.summary.active_priority ?? '━'}
                        </span>
                    </td>

                    {/* Created Date */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>{displayDate(checklist.created_at)}</span>
                        </div>
                    </td>

                    {/* Deadline */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <span>
                            {displayDate(checklist.summary.active_due_date)}
                        </span>
                    </td>

                    {/* Completed Date */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <span>━</span>
                    </td>
                </tr>
                {isExpanded &&
                    (ctm.reads.entries.get(checklist.id)?.state === 'loaded' ? (
                        <DropdownTask
                            selectedIds={selectedTaskIds}
                            toggleSelect={toggleTaskSelect}
                            tasks={tasks}
                        />
                    ) : (
                        <tr>
                            <td
                                colSpan={8}
                                className="text-muted-foreground px-5 py-4"
                                role="status"
                            >
                                {ctm.reads.entries.get(checklist.id)?.state ===
                                'error' ? (
                                    <>
                                        <span>
                                            {
                                                ctm.reads.entries.get(
                                                    checklist.id,
                                                )?.error
                                            }
                                        </span>{' '}
                                        <button
                                            type="button"
                                            onClick={() => ctm.load(checklist)}
                                        >
                                            Coba lagi
                                        </button>
                                    </>
                                ) : (
                                    'Memuat Task...'
                                )}
                            </td>
                        </tr>
                    ))}
            </Fragment>
        );
    };

    return (
        <>
            {checklists.length > 0 ? (
                checklists.map((checklist) => {
                    // Save to expandedIds if Checklist is Expanded
                    const isExpanded = ctm.expanded.includes(checklist.id);
                    // Save Task Data
                    const tasks =
                        ctm.reads.entries.get(checklist.id)?.data?.tasks ?? [];

                    return tableChecklistContent({
                        checklist,
                        isExpanded,
                        selectedIds,
                        toggleSelect,
                        tasks,
                    });
                })
            ) : (
                <tr>
                    <td
                        colSpan={8}
                        className="text-muted-foreground px-5 py-8 text-center"
                    >
                        Tidak ada data checklist.
                    </td>
                </tr>
            )}
        </>
    );
}
