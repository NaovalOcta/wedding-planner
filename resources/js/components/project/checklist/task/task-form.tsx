import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { TaskItem, taskPriority, taskStatus } from "@/types/project/task";
import { Form } from "@inertiajs/react";

type TaskFormProps = {
  close: () => void;
  task?: TaskItem
}

export default function TaskForm({
  close,
  task
}: TaskFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      TaskItem,
      "task_id" | "checklist_id" | "completed_at" | "created_at" | "updated_at"
    >
  >({
    title: "",
    description: "",
    status: taskStatus[0],
    priority: taskPriority[0],
    due_date: new Date(),
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      title: task?.title ?? "",
      description: task?.description ?? "",
      status: task?.status ?? taskStatus[0],
      priority: task?.priority ?? taskPriority[0],
      due_date: task?.due_date ?? new Date(),
    });
  }, [task]);

  return (
    <Form className="p-4 space-y-4" onSubmit={(e) => e.preventDefault()}>
      {/* Title */}
      <div>
        <label htmlFor="title" className="block text-sm font-medium mb-1">
          Title <span className="text-red-500">*</span>
        </label>
        <Input
          id="title"
          name="title"
          value={form.title}
          onChange={
            (e) => setForm({
              ...form,
              title: e.target.value
            })
          }
          placeholder="Masukkan judul task"
        />
      </div>
      {/* Description */}
      <div>
        <label htmlFor="description" className="block text-sm font-medium mb-1">
          Description
        </label>
        <Input
          id="description"
          name="description"
          value={form.description ?? ""}
          onChange={(e) =>
            setForm({
              ...form,
              description: e.target.value || undefined
            })
          }
          placeholder="Masukkan deskripsi singkat untuk checklist"
        />
      </div>
      {/* Status */}
      <div>
        <label htmlFor="status" className="block text-sm font-medium mb-1">
          Status <span className="text-red-500">*</span>
        </label>
        <Select
          name="status"
          value={form.status}
          onValueChange={
            (value) => setForm({
              ...form,
              status: value as TaskItem["status"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {taskStatus.map((status) => (
              <SelectItem key={status} value={status}>
                {status}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Priority */}
      <div>
        <label htmlFor="priority" className="block text-sm font-medium mb-1">
          Priority <span className="text-red-500">*</span>
        </label>
        <Select
          name="priority"
          value={form.priority}
          onValueChange={
            (value) => setForm({
              ...form,
              priority: value as TaskItem["priority"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih prioritas" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {taskPriority.map((priority) => (
              <SelectItem key={priority} value={priority}>
                {priority}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Due date */}
      <div>
        <label htmlFor="due_date" className="block text-sm font-medium mb-1">
          Due date <span className="text-red-500">*</span>
        </label>
        <Input
          id="due_date"
          name="due_date"
          type="date"
          value={
            form.due_date
              ? form.due_date.toISOString().split("T")[0]
              : new Date().toISOString().split("T")[0]
          }
          onChange={(e) =>
            setForm({
              ...form,
              due_date: new Date(e.target.value),
            })
          }
          className="cursor-pointer"
        />
      </div>
      {/* Action buttons */}
      <div className="gap-3 flex flex-col sm:flex-row justify-start pt-2">
        <Button
          variant="outline"
          type="button"
          onClick={close}
          className="hover:text-accent"
        >
          Cancel
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}