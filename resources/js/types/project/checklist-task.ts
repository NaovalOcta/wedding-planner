export const taskStatusEnum = [
  "",
  "todo",
  "in progress",
  "completed",
  "canceled"
];

export type TaskItem = {
  task_id: number
  checklist_id: number
  title: string
  description?: string | null
  due_date?: Date
  status?: "" | "todo" | "in progress" | "completed" | "canceled"
  priority?: "" | "low" | "medium" | "high"
  completed_at?: Date
  created_at: Date
  updated_at: Date
}