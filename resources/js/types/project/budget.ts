import type { ResourcePermissions, WeddingContext } from './checklist-task';

export type MoneyString = string;
export type BudgetDto = {
    id: number;
    name: string;
    estimated_amount: MoneyString;
    currency: 'idr';
    notes: string | null;
    budget_category: { id: number; name: string };
    expenses_count: number;
    total_expense: MoneyString;
    remaining_budget: MoneyString;
    is_over_budget: boolean;
    permissions: ResourcePermissions;
};
export type BudgetCategoryDto = {
    id: number;
    name: string;
    is_predefined: boolean;
    budgets_count: number;
    expenses_count: number;
    permissions: ResourcePermissions;
};
export type ExpenseDto = {
    id: number;
    vendor_name: string | null;
    wedding_vendor_id: number | null;
    amount: MoneyString;
    expense_date: string;
    description: string;
    notes: string | null;
    permissions: ResourcePermissions;
};
export type BudgetSummaryDto = {
    total_estimated_budget: MoneyString;
    total_expense: MoneyString;
    remaining_budget: MoneyString;
    is_over_budget: boolean;
    currency: 'idr';
};
export type BudgetIndexPageProps = {
    wedding: WeddingContext;
    weddingId: number;
    budgets: BudgetDto[];
    availableCategories: BudgetCategoryDto[];
    permissions: { create_budget: boolean; create_custom_category: boolean };
    summary: BudgetSummaryDto;
};
export type BudgetShowPageProps = {
    wedding: WeddingContext;
    weddingId: number;
    budget: BudgetDto;
    expenses: ExpenseDto[];
    availableCategories: BudgetCategoryDto[];
    permissions: { create_expense: boolean; create_custom_category: boolean };
};
export type CategoryMode = 'none' | 'persisted' | 'draft';
export type BudgetFormValues = {
    name: string;
    estimated_amount: string;
    notes: string;
    budget_category_id: string;
    custom_category_name: string;
};
export type ExpenseFormValues = {
    vendor_name: string;
    amount: string;
    expense_date: string;
    description: string;
    notes: string;
};
export type BudgetFieldKey = keyof BudgetFormValues;
export type ExpenseFieldKey = keyof ExpenseFormValues;
export type BudgetMutationPayload = {
    name: string;
    estimated_amount: MoneyString;
    notes: string | null;
} & (
    | { budget_category_id: number; custom_category_name?: never }
    | { custom_category_name: string; budget_category_id?: never }
);
export type ExpenseMutationPayload = {
    amount: MoneyString;
    expense_date: string;
    description: string;
    notes: string | null;
    vendor_name?: string | null;
};
export type PayloadResult<T, K extends string> =
    | { ok: true; payload: T }
    | { ok: false; errors: Partial<Record<K, string>> };
export type PendingMutationRef = { current: boolean };
