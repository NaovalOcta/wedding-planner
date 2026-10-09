// type BudgetCategory = {
//   category_id: number,
//   name:  "" | "venue" | "catering" | "decoration" | "documentation" 
//       | "make up" | "attire" | "entertaintment" | "souvenir" 
//       | "other"
// }

export type BudgetCategoryEnum = {
  name: undefined | "venue" | "catering" | "decoration" | "documentation"
  | "make up" | "attire" | "entertaintment" | "souvenir"
  | "other"
}

export const budgetCategoryEnum = [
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
  category: BudgetCategoryEnum
  estimated_amount: number,
  total_paid?: number,
  remaining_amount?: number,
  notes?: string,
}

export type BudgetArrayItemProps = {
  budgets: BudgetItem[]
}

export type BudgetExpenseItem = {
  expense_id: number;
  budget_id: number;
  vendor_name: string;
  description?: string;
  amount: number;
  expense_date: Date;
  payment_status?: string;
};

export type BudgetPaymentFormProps = {
  budget?: BudgetItem
  payment?: BudgetExpenseItem
};








