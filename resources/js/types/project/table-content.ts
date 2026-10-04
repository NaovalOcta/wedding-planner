import { TaskItem } from "./checklist-task";
import { ChecklistItem } from "./checklist";

export type TableContentProps = {
  checklist: ChecklistItem,
  isExpanded: boolean,
  selectedIds: number[],
  toggleSelect: (taskId: number) => void,
  tasks: TaskItem[],
}