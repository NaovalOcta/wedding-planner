import { TaskItem } from "./checklist-task";
import { ChecklistItem } from "./checklist";
import { BudgetItem } from "./budget";

export type ChecklistTableContentProps = {
  checklist: ChecklistItem,
  isExpanded: boolean,
  selectedIds: number[],
  toggleSelect: (taskId: number) => void,
  tasks: TaskItem[],
}

export type TaskTableContentProps = {
  tasks: TaskItem[],
  selectedIds: number[],
  toggleSelect: (taskId: number) => void,
}

export type SingleTaskTableContentProps = {
  task: TaskItem,
  selectedIds: number[],
  toggleSelect: (taskId: number) => void,
}


export type BudgetTableContentProps = {
  budgets: BudgetItem[],
  selectedIds: number[],
  toggleSelect: (budgetId: number) => void,
}

export type SingleBudgetTableContentProps = {
  budget: BudgetItem,
  selectedIds: number[],
  toggleSelect: (budgetId: number) => void,
}