// type BudgetCategory = {
//   category_id: number,
//   name:  "" | "venue" | "catering" | "decoration" | "documentation" 
//       | "make up" | "attire" | "entertaintment" | "souvenir" 
//       | "other"
// }

export type BudgetCategoryEnum = {
  name: "" | "venue" | "catering" | "decoration" | "documentation"
  | "make up" | "attire" | "entertaintment" | "souvenir"
  | "other"
}

export const budgetCategoryEnum = [
  "",
  "venue",
  "catering",
  "decoration",
  "documentation",
  "make up",
  "attire",
  "entertaintment",
  "souvenir",
  "other",
];

export type BudgetItem = {
  budget_id: number
  name: string
  estimated_amount: number,
  notes?: string,
  total_paid?: number,
  remaining_amount?: number,
  category: BudgetCategoryEnum
}

export type BudgetArrayItemProps = {
  budgets: BudgetItem[]
}



