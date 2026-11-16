import { ChecklistItem } from "@/types/project/checklist";
import { emptyTaskDummy, taskDummy } from "./task";

export const checklistDummy: ChecklistItem[] = [
  {
    checklist_id: 1,
    title: "Checklist A",
    description: "Checklist Untuk Acara Pernikahan",
    createdAt: new Date('2026-10-01'),
    updatedAt: new Date('2026-10-05'),
    tasks: emptyTaskDummy
  },
  {
    checklist_id: 2,
    title: "Checklist A",
    description: "Checklist Untuk Acara Pernikahan",
    createdAt: new Date('2026-10-01'),
    updatedAt: new Date('2026-10-05'),
    tasks: taskDummy
  },
  {
    checklist_id: 3,
    title: "Checklist A",
    description: "Checklist Untuk Acara Pernikahan",
    createdAt: new Date('2026-10-01'),
    updatedAt: new Date('2026-10-05'),
    tasks: taskDummy
  },
]