export const taskStatusEnum = [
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
  status?: undefined | "todo" | "in progress" | "completed" | "canceled"
  priority?: undefined | "low" | "medium" | "high"
  completed_at?: Date
  created_at: Date
  updated_at: Date
}