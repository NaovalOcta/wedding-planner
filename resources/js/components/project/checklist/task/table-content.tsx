import { Button } from "@/components/ui/button";
import { ChecklistArrayProps, ChecklistItem } from "@/types/project/checklist";
import { TableContentProps, TaskTableContentProps } from "@/types/project/table-content";
import { Link, router, usePage } from "@inertiajs/react";
import { ChevronRight, CirclePlus, PanelLeftOpen, Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import ChecklistForm from "@/components/project/checklist/checklist-form";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { TaskItem } from "@/types/project/checklist-task";
import TaskForm from "@/components/project/checklist/task/task-form";

export default function TaskTableContent({ checklist, selectedIds, toggleSelect, tasks }: TableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  const getStatusColor = (status: string) => {
    switch (status) {
      case 'todo':
        return 'bg-card-tag-todo'
      case 'completed':
        return 'bg-card-tag-completed';
      case 'canceled':
        return 'bg-card-tag-canceled';
      case 'in progress':
      default:
        return 'bg-card-tag-in-progress';
    }
  };

  const getPriorityColor = (status: string) => {
    switch (status) {
      case 'high':
        return <i className="fa-solid fa-angles-up fa-fw text-red-500"></i>
      case 'medium':
        return <i className="fa-solid fa-chevron-up fa-fw text-orange-400"></i>
      case 'low':
      default:
        return <i className="fa-solid fa-chevron-down fa-fw text-blue-400"></i>
    }
  };

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Open Task Form with Drawer
  const handleOpenTaskForm = (task: TaskItem): void => {
    open<TaskItem>({
      title: task.title,
      description: task.description ?? '━',
      render: ({ close }) => (
        <TaskForm
          close={close}
          task={task}
        />
      )
    })
  }

  // Handle Open Task Form with Drawer
  const handleCreateTaskForm = (): void => {
    open<TaskItem>({
      title: 'Create New Task',
      description: 'Silahkan lengkapi data dibawah untuk membuat task baru',
      render: ({ close }) => (
        <TaskForm
          close={close}
        />
      )
    })
  }

  const tableChecklistContent = (
    { task, selectedIds, toggleSelect }: TaskTableContentProps
  ) => {
    return (
      <>
        {/* Baris Task */}
        <tr
          key={task.task_id}
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(task.task_id))}
              onChange={() => toggleSelect(Number(task.task_id))}
            />
          </td>
          {/* Nama task */}
          <td
            className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer"
            title={task.title}
          >
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="gap-1 flex items-center">
                {/* Title & Amount of Task */}
                <div className="flex flex-col item-start">
                  {task.title}
                </div>
              </div>
              <div className="gap-2 flex flex-row">
                {/* Tombol Open */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleOpenTaskForm(task)}
                  title="Edit Task"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(checklist.checklist_id)}
                  title="Hapus Checklist"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Deskripsi */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={task.description ?? ""}
          >
            {task.description || "━"}
          </td>
          {/* Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground ">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white rounded-sm capitalize ${getStatusColor(task.status || "todo")}`}>
              {task.status}
            </div>
          </td>

          {/* Priority */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            <span className={`py-0.5 gap-2 flex items-center justify-start text-foreground capitalize`}>
              {getPriorityColor(task.priority || "low")}
              {task.priority || '━'}
            </span>
          </td>

          {/* Tanggal Dibuat */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.created_at.toDateString() || '━'}</span>
            </div>
          </td>

          {/* Tanggal Deadline */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.due_date?.toDateString() || '━'}</span>
            </div>
          </td>

          {/* Tanggal Diselesaikan */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.completed_at?.toDateString() || '━'}</span>
            </div>
          </td>
        </tr>
      </>
    )
  }

  return (
    <>
      {tasks.length > 0 ? (
        tasks.map((task) => {
          return tableChecklistContent(
            { task, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data checklist.
          </td>
        </tr>
      )}
    </>
  );
}