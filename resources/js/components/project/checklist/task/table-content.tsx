import { Button } from "@/components/ui/button";
import { SingleTaskTableContentProps, TaskTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { TaskItem } from "@/types/project/task";
import TaskForm from "@/components/project/checklist/task/task-form";
import { Badge } from "@/components/ui/badge";

export default function TaskTableContent({ tasks, selectedIds, toggleSelect }: TaskTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  /**
   * Get Wedding Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "w-full px-5 text-white text-xs";

    switch (status) {
      case 'todo':
        return <Badge className={`${baseBadgeStyle} bg-stone-500 capitalize`}>{status}</Badge>;
      case 'completed':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'canceled':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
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

  // Handle Edit Task Form with Drawer
  const handleEditTaskForm = (task: TaskItem): void => {
    open<TaskItem>({
      title: task.title,
      description: "Silahkan isi dan ubah data dibawah ini untuk mengubah data Task",
      render: ({ close }) => (
        <TaskForm
          close={close}
          task={task}
        />
      )
    })
  }

  /**
   * Format Date to Indonesia Date format
   * Example: 09 Jan 2026
   */
  const handleDateFormat = (date: Date) => {
    return date.toLocaleDateString("id-ID", {
      year: "numeric",
      month: "short",
      day: "numeric",
    })
  }

  const tableTaskContent = (
    { task, selectedIds, toggleSelect }: SingleTaskTableContentProps
  ) => {
    return (
      <>
        {/* Task Row */}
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
          {/* Name Task */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              {/* Title */}
              <div className="flex flex-col item-start truncate">
                {task.title}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditTaskForm(task)}
                  title="Edit Task"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(task.task_id)}
                  title="Hapus Task"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Description */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {task.description || "━"}
          </td>

          {/* Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground ">
            {getStatusBadge(task.status || "todo")}
          </td>

          {/* Priority */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            <span className={`py-0.5 gap-2 flex items-center justify-start text-foreground capitalize`}>
              {getPriorityColor(task.priority || "low")}
              {task.priority || '━'}
            </span>
          </td>

          {/* Created Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.created_at ? handleDateFormat(task.created_at) : "━"}</span>
            </div>
          </td>

          {/* Due Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.due_date ? handleDateFormat(task.due_date) : "━"}</span>
            </div>
          </td>

          {/* Completed Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{task.completed_at ? handleDateFormat(task.completed_at) : "━"}</span>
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
          return tableTaskContent(
            { task, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Task.
          </td>
        </tr>
      )}
    </>
  );
}