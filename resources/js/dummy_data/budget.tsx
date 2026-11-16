import { BudgetItem, BudgetExpenseItem } from "@/types/project/budget";

export const dummyBudgetPayments: BudgetExpenseItem[] = [
  {
    expense_id: 1,
    budget_id: 1,
    vendor_name: "Grand Ballroom & Catering Co.",
    description: "Pendaftaran DP",
    amount: 10000000,
    expense_date: new Date("2025-02-01"),
    payment_status: "paid",
  },
  {
    expense_id: 2,
    budget_id: 1,
    vendor_name: "Dekorasi Pelaminan Indah",
    description: "Pendaftaran DP",
    amount: 5000000,
    expense_date: new Date("2025-02-02"),
    payment_status: "paid",
  },
];

export const dummyEmptyBudgetPayments: BudgetExpenseItem[] = [];

export const budgetDummy: BudgetItem[] = [
  {
    budget_id: 1,
    name: "Venue - Gedung Serbaguna",
    estimated_amount: 10000000,
    total_paid: 15000,
    remaining_amount: 10000000 - 15000,
    category: {
      name: "venue"
    },
    notes: "Disewa tanggal 17 Agustus 2024, jam 09.00 - 15.00",
    expenses: []
  },
  {
    budget_id: 2,
    name: "Katering - Seafood Restaurant",
    estimated_amount: 20000000,
    total_paid: 10000,
    remaining_amount: 20000000 - 10000,
    category: {
      name: "catering"
    },
    notes: "Buffet untuk 500 orang, menu mix Asia-Indonesia",
    expenses: dummyBudgetPayments
  },
  {
    budget_id: 3,
    name: "Dekorasi - Rustic Natural",
    total_paid: 20000,
    estimated_amount: 5000000,
    remaining_amount: 5000000 - 20000,
    category: {
      name: "decoration"
    },
    notes: "Dekorasi bunga segar dan kayu-kayuan",
    expenses: dummyBudgetPayments
  }
];