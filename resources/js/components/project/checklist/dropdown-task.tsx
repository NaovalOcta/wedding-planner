import { Button } from "@/components/ui/button";
import TaskForm from "@/components/project/checklist/task/task-form";
import { TaskItem } from "@/types/project/task";
import { ChecklistTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { PanelLeftOpen, Pencil, Trash2Icon } from "lucide-react";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { Input } from "@/components/ui/input";
import { Fragment } from "react/jsx-runtime";
import { Badge } from "@/components/ui/badge";

export default function DropdownTask({
  checklist,
  isExpanded,
  selectedIds,
  toggleSelect,
  tasks
}: ChecklistTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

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

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Open Task Form with Drawer
  const handleEditTaskForm = (task: TaskItem): void => {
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

  return <>
    {/* Dropdown Task */}
    {isExpanded && (
      tasks.length > 0 ? (
        <>
          {tasks.map((task, index) => (
            <Fragment key={index}>
              {/* Checklist Row */}
              <tr
                key={task.task_id}
                className="divide-x divide-border text-xs border-l-2 border-primary/40 bg-stone-200/60">
                {/* Empty Checkbox */}
                <td className="w-15 px-5 py-3.5 font-semibold">
                  <Input
                    type="checkbox"
                    className="max-w-4 h-4 accent-primary cursor-pointer"
                    checked={selectedIds.includes(Number(checklist.checklist_id))}
                    onChange={() => toggleSelect(Number(checklist.checklist_id))}
                  />
                </td>
                {/* Title */}
                <td className="max-w-45 pl-13 px-2 py-4 group truncate whitespace-nowrap text-black font-semibold cursor-pointer">
                  <div className="gap-5 flex flex-row justify-between items-center">
                    <span className="">
                      {task.title || '━'}
                    </span>
                    <div className="space-x-2">
                      {/* Edit Button */}
                      <Button
                        variant="outline"
                        size="sm"
                        className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                        title="Edit Task"
                        onClick={() => handleEditTaskForm(task)}
                        asChild
                      >
                        <span>
                          <Pencil className="size-4.5" />
                        </span>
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
                {/* Deskripsi */}
                <td
                  className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
                >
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
                    {task.priority || 'low'}
                  </span>
                </td>

                {/* Created Date */}
                <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
                  <div className="flex items-center gap-2">
                    <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                    <span>{task.created_at ? handleDateFormat(task.created_at) : '━'}</span>
                  </div>
                </td>

                {/* Due Date */}
                <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
                  <div className="flex items-center gap-2">
                    <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                    <span>{task.due_date ? handleDateFormat(task.due_date) : '━'}</span>
                  </div>
                </td>

                {/* Completed Date */}
                <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
                  <div className="flex items-center gap-2">
                    <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                    <span>{task.completed_at ? handleDateFormat(task.completed_at) : '━'}</span>
                  </div>
                </td>
              </tr>
            </Fragment>
          ))}
        </>
      ) : (
        <>
          <td colSpan={8} className="rounded-lg border border-dashed border-border py-8 text-center">
            <p className="text-sm text-muted-foreground">
              Belum ada task pada checklist ini.
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
              Tambahkan task untuk mulai menyusun
              pekerjaan.
            </p>
          </td>
        </>
      )
    )}
  </>
}