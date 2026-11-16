import { TaskItem } from "@/types/project/task";

export const taskDummy: TaskItem[] = [
  {
    task_id: 0,
    checklist_id: 0,
    title: "Task A",
    description: "Deskripsi Task A",
    status: "in progress",
    priority: "high",
    created_at: new Date('2026-10-01'),
    due_date: new Date('2026-10-20'),
    completed_at: new Date('2026-10-15'),
    updated_at: new Date('2026-10-01'),
  },
  {
    task_id: 1,
    checklist_id: 0,
    title: "Task B",
    description: "Deskripsi Task B",
    status: "in progress",
    priority: "medium",
    created_at: new Date('2026-10-01'),
    due_date: new Date('2026-10-20'),
    completed_at: new Date('2026-10-15'),
    updated_at: new Date('2026-10-01'),
  },
  {
    task_id: 2,
    checklist_id: 0,
    title: "Task C",
    description: "Deskripsi Taks C",
    status: "completed",
    priority: "low",
    created_at: new Date('2026-10-01'),
    due_date: new Date('2026-10-20'),
    completed_at: new Date('2026-10-15'),
    updated_at: new Date('2026-10-01'),
  }
]

export const emptyTaskDummy: TaskItem[] = []