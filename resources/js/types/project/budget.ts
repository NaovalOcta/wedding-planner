// type BudgetCategory = {
//   category_id: number,
//   name:  "" | "venue" | "catering" | "decoration" | "documentation"
//       | "make up" | "attire" | "entertaintment" | "souvenir"
//       | "other"
// }

export type BudgetCategoryEnum = {
    category_id?: number;
    name: string;
};

export type BudgetItem = {
    budget_id: number;
    name: string;
    category: BudgetCategoryEnum;
    estimated_amount: number;
    total_paid?: number;
    remaining_amount?: number;
    notes?: string;
};

export type BudgetArrayItemProps = {
    budgets: BudgetItem[];
};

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
    budget?: BudgetItem;
    payment?: BudgetExpenseItem;
};

export type BudgetPermissions = { update: boolean; delete: boolean };
export type BudgetCategoryDTO = {
    id: string;
    name: string;
    is_predefined: boolean;
    budgets_count: number;
    expenses_count: number;
    permissions: BudgetPermissions;
};
export type BudgetFinancials = {
    total_estimated_budget: string;
    total_expense: string;
    remaining_budget: string;
    is_over_budget: boolean;
    currency: string;
    known_paid_amount: string;
    unknown_payment_expenses_count: number;
    payment_data_complete: boolean;
    total_paid_amount: string | null;
    remaining_payment: string | null;
    budget_utilization_percentage: string | null;
    payment_progress_percentage: string | null;
};
export type BudgetDTO = BudgetFinancials & {
    id: string;
    name: string;
    estimated_amount: string;
    notes: string | null;
    budget_category: { id: string; name: string };
    expenses_count: number;
    permissions: BudgetPermissions;
};
export type ExpenseDTO = {
    id: string;
    name: string | null;
    source: 'manual' | 'vendor_agreement' | 'historical_vendor_agreement';
    mode:
        | 'manual_linked'
        | 'manual_unlinked'
        | 'auto_active'
        | 'auto_cancelled'
        | 'historical';
    vendor_name: string | null;
    wedding_vendor_id: string | null;
    vendor: {
        id: string;
        vendor_name: string;
        budget_category: { id: string; name: string };
        booking_status: 'not_booked' | 'booked' | 'cancelled';
        priority: 'low' | 'medium' | 'high' | 'urgent';
    } | null;
    description: string | null;
    amount: string;
    paid_amount: string | null;
    expense_date: string;
    notes: string | null;
    permissions: BudgetPermissions;
    obligation: {
        eligible: boolean;
        fingerprint: string | null;
        paid_amount: string | null;
    };
    capabilities: {
        name: boolean;
        vendor: boolean;
        payee: boolean;
        amount: boolean;
        expense_date: boolean;
        paid_amount: boolean;
        description: boolean;
        notes: boolean;
        delete: boolean;
    };
};
export type VendorSelectorPage = {
    data: {
        id: string;
        vendor_name: string;
        budget_category: { id: string; name: string };
        booking_status: 'not_booked' | 'booked' | 'cancelled';
        priority: 'low' | 'medium' | 'high' | 'urgent';
    }[];
    links: { url: string | null; label: string; active: boolean }[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};
export type ExpenseEnvelope = {
    weddingId: string;
    budget: BudgetDTO;
    expenses: ExpenseDTO[];
    permissions: { create_expense: boolean };
};
export type BudgetPageProps = {
    [key: string]: unknown;
    weddingId: string;
    budgets: BudgetDTO[];
    availableCategories: BudgetCategoryDTO[];
    permissions: {
        create_budget: boolean;
        create_custom_category: boolean;
        create_expense?: boolean;
    };
    summary: BudgetFinancials;
    activeBudgetId: string | null;
    budget: BudgetDTO | null;
    expenses: ExpenseDTO[];
    vendorSelector?: VendorSelectorPage;
};
