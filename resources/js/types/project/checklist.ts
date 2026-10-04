import { TaskItem } from "./checklist-task";

export type ChecklistItem = {
  checklist_id: number;
  title: string;
  description?: string;
  createdAt?: Date;
  updatedAt?: Date;
  tasks?: TaskItem[];
}

export type ChecklistArrayProps = {
  checklists: ChecklistItem[];
}

export type ChecklistTableProps = {
  checklists: ChecklistItem[];
  selectedIds: number[];
  toggleSelect: (taskId: number) => void,
}

export type ChecklistProps = {
  checklist: ChecklistItem;
}