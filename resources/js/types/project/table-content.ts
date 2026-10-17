import { TaskItem } from "./task";
import { ChecklistItem } from "./checklist";
import { BudgetItem } from "./budget";
import { VendorItem } from "./vendor";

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


export type VendorTableContentProps = {
  vendors: VendorItem[],
  selectedIds: number[],
  toggleSelect: (vendorId: number) => void,
}

export type SingleVendorTableContentProps = {
  vendor: VendorItem,
  selectedIds: number[],
  toggleSelect: (vendorId: number) => void,
}