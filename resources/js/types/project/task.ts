export const taskStatus = [
  "todo",
  "in progress",
  "completed",
  "canceled"
];

export const taskPriority = [
  "low",
  "medium",
  "high"
];

export type taskStatusEnum = typeof taskStatus[number]
export type taskPriorityEnum = typeof taskPriority[number]

export type TaskItem = {
  task_id: number
  checklist_id: number
  title: string
  description?: string | null
  due_date?: Date
  status?: taskStatusEnum
  priority?: taskPriorityEnum
  completed_at?: Date
  created_at: Date
  updated_at: Date
}