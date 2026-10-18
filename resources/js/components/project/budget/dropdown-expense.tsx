import { Button } from "@/components/ui/button";
import { BudgetItem, BudgetExpenseItem } from "@/types/project/budget";
import { dummyBudgetPayments } from "@/dummy_data/budget";
import { Plus, PenBoxIcon, Trash2Icon, Wallet, Receipt } from "lucide-react";
import ExpensesForm from "@/components/project/budget/expenses-form";
import { useDrawerForm } from "@/hooks/use-drawer-form";

interface DropdownExpenseProps {
  budget: BudgetItem;
  isExpanded: boolean;
  payments?: BudgetExpenseItem[];
}

export default function DropdownExpense({
  budget,
  isExpanded,
  payments = dummyBudgetPayments,
}: DropdownExpenseProps) {
  if (!isExpanded) return null;
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Total Paid Calculation
  const totalPaid = budget.total_paid
    ?? payments.reduce(
      (sum, p) =>
        sum + p.amount,
      0
    );
  // Remaining Amount Calculation
  const remainingAmount = budget.remaining_amount
    ?? Math.max(
      0,
      budget.estimated_amount - totalPaid
    );

  // Used to delete budget
  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Create Expense Form with Drawer
  const handleCreateExpenseForm = (): void => {
    open<BudgetExpenseItem>({
      title: 'Create New Expenses',
      description: 'Silahkan lengkapi data dibawah untuk membuat pengeluaran baru',
      render: ({ close }) => (
        <ExpensesForm
          close={close}
        />
      )
    })
  }

  // Handle Edit Budget Expense Form with Drawer
  const handleEditExpenseForm = (expense: BudgetExpenseItem): void => {
    open<BudgetExpenseItem>({
      title: expense.vendor_name,
      description: 'Silahkan lengkapi data dibawah untuk mengedit pengeluaran',
      render: ({ close }) => (
        <ExpensesForm
          close={close}
          expense={expense}
        />
      )
    })
  }

  return (
    <tr className="border-b border-border bg-muted/20 transition-all">
      <td colSpan={8} className="p-4 sm:p-6">
        <div className="p-5 gap-5 flex flex-col  justify-between rounded-lg border border-border bg-card shadow-xs">
          {/* Expenses Summary Section */}
          <div className="w-full flex flex-row md:flex-col items-center md:items-start">
            {/* Header */}
            <h4 className="mb-6 text-base font-bold">
              Ringkasan Pembayaran
            </h4>
            {/* Detail Summary */}
            <div className="w-full gap-4 grid grid-cols-1">
              {/* Total Paid */}
              <div className="w-full flex items-center gap-3.5 rounded-lg border border-border bg-muted/30 p-4">
                <div className="flex size-10 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                  <Wallet className="size-5" />
                </div>
                <div>
                  <p className="text-xs text-muted-foreground font-medium">Total Pembayaran</p>
                  <p className="text-lg font-bold text-emerald-600 dark:text-emerald-400">
                    Rp {totalPaid.toLocaleString("id-ID")}
                  </p>
                </div>
              </div>
              {/* Remaining Amount */}
              <div className="w-full flex items-center gap-3.5 rounded-lg border border-border bg-muted/30 p-4">
                <div className="flex size-10 items-center justify-center rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-400">
                  <Receipt className="size-5" />
                </div>
                <div>
                  <p className="text-xs text-muted-foreground font-medium">Jumlah Tersisa</p>
                  <p className="text-lg font-bold text-rose-600 dark:text-rose-400">
                    Rp {remainingAmount.toLocaleString("id-ID")}
                  </p>
                </div>
              </div>
            </div>
          </div>

          <div className="w-full space-y-5">
            {/* Header & Add Payment Button */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h4 className="text-base font-semibold text-foreground">
                  Daftar Pembayaran
                </h4>
                <p className="text-xs text-muted-foreground">
                  Daftar pengeluaran dan vendor terkait anggaran ini
                </p>
              </div>
              {/* Add Expenses Button */}
              <Button
                className="gap-2 cursor-pointer w-fit"
                onClick={handleCreateExpenseForm}
              >
                <Plus className="size-4" />
                <span>Tambah Pembayaran</span>
              </Button>
            </div>
            {/* Payment Item List Table */}
            {/**
             * NOTES:
             * - Pisah menjadi File Baru
             * - Tambahkan Bulk Delete Functionality
             */}
            <div className="overflow-x-auto rounded-md border border-border">
              <table className="w-full text-left text-xs">
                {/* Table Header */}
                <thead className="border-b border-border bg-muted/50 text-muted-foreground uppercase font-semibold">
                  <tr className="divide-x divide-border">
                    <th className="px-4 py-3">Vendor Name</th>
                    <th className="px-4 py-3">Description</th>
                    <th className="px-4 py-3">Payment Amount</th>
                    <th className="px-4 py-3">Expense Date</th>
                    <th className="px-4 py-3 text-center w-28">Action</th>
                  </tr>
                </thead>
                {/* Table Content */}
                <tbody className="divide-y divide-border">
                  {payments.length > 0 ? (
                    payments.map((item) => (
                      <tr key={item.expense_id} className="divide-x divide-border hover:bg-muted/30 transition-colors">
                        <td className="px-4 py-3 font-medium text-foreground">{item.vendor_name}</td>
                        <td className="px-4 py-3 text-muted-foreground">
                          {item.description}
                        </td>
                        <td className="px-4 py-3 font-semibold text-emerald-600 dark:text-emerald-400">
                          Rp {item.amount.toLocaleString("id-ID")}
                        </td>
                        <td className="px-4 py-3 text-muted-foreground">
                          {new Date(item.expense_date).toLocaleDateString("id-ID", {
                            year: "numeric",
                            month: "short",
                            day: "numeric",
                          })}
                        </td>
                        <td className="px-4 py-3 text-center">
                          {/* Action Button */}
                          <div className="flex items-center justify-center gap-1.5">
                            <Button
                              variant="outline"
                              size="sm"
                              className="text-muted-foreground hover:text-amber-500 cursor-pointer"
                              onClick={() => handleEditExpenseForm(item)}
                              title="Edit Pembayaran"
                            >
                              <PenBoxIcon />
                            </Button>
                            <Button
                              variant="outline"
                              size="sm"
                              className="text-muted-foreground hover:text-destructive cursor-pointer"
                              onClick={() => handleDelete(item.expense_id)}
                              title="Hapus Pembayaran"
                            >
                              <Trash2Icon />
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td colSpan={4} className="px-4 py-6 text-center text-muted-foreground">
                        Belum ada item pembayaran.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </td>
    </tr>
  );
}
