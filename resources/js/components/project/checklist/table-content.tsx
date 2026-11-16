import { Button } from "@/components/ui/button";
import { ChecklistItem } from "@/types/project/checklist";
import { Link, usePage } from "@inertiajs/react";
import { ChevronRight, CirclePlus, Pencil, Trash2Icon } from "lucide-react";
import { Fragment, useState } from "react";
import DropdownTask from "./dropdown-task";
import { Input } from "@/components/ui/input";
import ChecklistForm from "@/components/project/checklist/checklist-form";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { TaskItem } from "@/types/project/task";
import TaskForm from "@/components/project/checklist/task/task-form";
import { ChecklistTableProps } from "@/types/project/checklist";
import { task as checklist_task } from "@/routes/project/checklist";
import { ChecklistTableContentProps } from "@/types/project/table-content";
import { Badge } from "@/components/ui/badge";

export default function TableContent({ checklists, selectedIds, toggleSelect }: ChecklistTableProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Save Checklist ID that has been opened
  const [expandedIds, setExpandedIds] = useState<number[]>([]);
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

  // Calculate Checklist Progress
  const checkChecklistProgress = (checklist: ChecklistItem) => {
    const tasks = checklist.tasks ?? [];
    const totalTasks = tasks.length;
    const completedTasks = tasks.filter((task) => task.status === "completed").length;

    if (completedTasks >= totalTasks) {
      return "completed";
    } else if (completedTasks < totalTasks && completedTasks > 0) {
      return "in progress";
    } else {
      return "todo";
    }
  }

  // Used to open and close the dropdown task
  const toggleDropdown = (id: number) => {
    setExpandedIds((prev) =>
      prev.includes(id)
        ? prev.filter((item) => item !== id)
        : [...prev, id]
    );
  };

  // Used to delete checklist
  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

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

  // Handle Open Checklist Form with Drawer
  const handleOpenChecklistForm = (checklist: ChecklistItem): void => {
    open<ChecklistItem>({
      title: checklist.title,
      description: checklist.description ?? '━',
      render: ({ close }) => (
        <ChecklistForm
          close={close}
          checklist={checklist}
        />
      )
    })
  }

  const tableChecklistContent = (
    { checklist, isExpanded, selectedIds, toggleSelect, tasks }: ChecklistTableContentProps
  ) => {
    return (
      <Fragment key={checklist.checklist_id}>
        <tr
          key={checklist.checklist_id}
          className={
            `divide-x divide-border transition-colors text-xs hover:bg-muted/30 ${isExpanded ? "bg-muted/20" : ""
            }`}
        >
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(checklist.checklist_id))}
              onChange={() => toggleSelect(Number(checklist.checklist_id))}
            />
          </td>
          {/* Name */}
          <td
            className="group max-w-45 truncate whitespace-nowrap px-2 py-4 font-semibold cursor-pointer"
            title={checklist.title || ""}
          >
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="gap-1 flex items-center">
                {/* Dropdown Button */}
                <Button
                  variant="action"
                  size="icon"
                  title={
                    isExpanded
                      ? "Tutup daftar task"
                      : "Buka daftar task"
                  }
                  className={`${(checklist.tasks?.length ?? 0) === 0 && 'invisible'}`}
                  onClick={() =>
                    toggleDropdown(Number(checklist.checklist_id))
                  }
                  disabled={(checklist.tasks?.length ?? 0) === 0}
                >
                  <ChevronRight className={`size-4.5 ${isExpanded ? `rotate-90` : ``} transition-all duration-200`} />
                </Button>

                {/* Title & Amount of Task */}
                <div className="flex flex-col item-start hover:text-accent cursor-pointer">
                  <Link title="Buka Daftar Task" href={
                    isAdmin
                      ? checklist_task({
                        role: "admin",
                        id: 1,
                        checklist_id: Number(checklist.checklist_id)
                      })
                      :
                      checklist_task({
                        role: "member",
                        id: 1,
                        checklist_id: Number(checklist.checklist_id)
                      })
                  }>
                    <div className="flex flex-col truncate">
                      {checklist.title}
                      <span className="text-sm font-normal text-muted-foreground">
                        <span className="capitalize">
                          {tasks.filter((task) => task.status === "completed").length} {' '}
                        </span>
                        / {tasks.length} Tasks
                      </span>
                    </div>
                  </Link>
                </div>
              </div>
              <div className="gap-2 flex flex-row">
                {/* Add Task Button */}
                {isAdmin && (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible hover:text-emerald-500 text-muted-foreground cursor-pointer"
                    title="Tambahkan Task"
                    onClick={handleCreateTaskForm}
                    asChild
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
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleOpenChecklistForm(checklist)}
                  title="Edit Checklist"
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

          {/* Description */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={checklist.description || ""}
          >
            {checklist.description || "-"}
          </td>

          {/* Status */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground "
            title={`${checkChecklistProgress(checklist) || ""}`}
          >
            {getStatusBadge(checkChecklistProgress(checklist))}

          </td>

          {/* Priority */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground ">
            <span>━</span>
          </td>

          {/* Created Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{checklist.createdAt?.toLocaleDateString("id-ID", {
                year: "numeric",
                month: "short",
                day: "numeric",
              }) || "━"}</span>
            </div>
          </td>

          {/* Deadline */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <span>━</span>
          </td>

          {/* Completed Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <span>━</span>
          </td>
        </tr>
        <DropdownTask
          checklist={checklist}
          isExpanded={isExpanded}
          selectedIds={selectedIds}
          toggleSelect={toggleSelect}
          tasks={tasks}
        />
      </Fragment>
    )
  }

  return (
    <>
      {checklists.length > 0 ? (
        checklists.map((checklist) => {
          // Save to expandedIds if Checklist is Expanded
          const isExpanded = expandedIds.includes(Number(checklist.checklist_id));
          // Save Task Data
          const tasks = checklist.tasks ?? [];

          return tableChecklistContent(
            { checklist, isExpanded, selectedIds, toggleSelect, tasks }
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