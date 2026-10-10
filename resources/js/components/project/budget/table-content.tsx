import { Button } from "@/components/ui/button";
import { BudgetTableContentProps, SingleBudgetTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { DollarSign, PenBoxIcon, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import BudgetForm from "@/components/project/budget/budget-form";
import { BudgetItem } from "@/types/project/budget";
import DropdownExpense from "./dropdown-expense";
import { useState } from "react";

export default function BudgetTableContent({ budgets, selectedIds, toggleSelect }: BudgetTableContentProps) {
  // Check if User is Admin
  // const { url } = usePage();
  // const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Used as state to expand/close payment dropdown
  const [expandedBudgetIds, setExpandedBudgetIds] = useState<number[]>([]);
  // Used to toggle payment dropdown
  const togglePayment = (id: number) => {
    setExpandedBudgetIds((prev) =>
      prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
    );
  };

  const getCategoryIcon = (category: string) => {
    switch (category) {
      case 'venue':
        return <i className="fa-solid fa-house fa-fw"></i>
      case 'catering':
        return <i className="fa-solid fa-utensils fa-fw"></i>
      case 'decoration':
        return <i className="fa-solid fa-magic fa-fw"></i>
      case 'documentation':
        return <i className="fa-solid fa-camera fa-fw"></i>
      case 'make up':
        return <i className="fa-solid fa-gem fa-fw"></i>
      case 'attire':
        return <i className="fa-solid fa-clothes fa-fw"></i>
      case 'entertaintment':
        return <i className="fa-solid fa-music fa-fw"></i>
      case 'souvenir':
        return <i className="fa-solid fa-gift fa-fw"></i>
      case 'other':
      default:
        return <i className="fa-solid fa-coin fa-fw"></i>
    }
  };

  // Used to delete budget
  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Open Budget Form with Drawer
  const handleEditBudgetForm = (budget: BudgetItem): void => {
    open<BudgetItem>({
      title: budget.name,
      description: '',
      render: ({ close }) => (
        <BudgetForm
          close={close}
          budget={budget}
        />
      )
    })
  }

  // Used to render budget table content
  const tableBudgetContent = (
    { budget, selectedIds, toggleSelect }: SingleBudgetTableContentProps
  ) => {
    return (
      <>
        {/* Row Budget */}
        <tr
          key={budget.budget_id}
          className={
            `divide-x divide-border transition-colors hover:bg-muted/30 text-xs`}
        >
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(budget.budget_id))}
              onChange={() => toggleSelect(Number(budget.budget_id))}
            />
          </td>
          {/* Name */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold"
            title={budget.name}
          >
            <div className="gap-5 flex flex-row justify-between items-center">
              {budget.name}
            </div>
          </td>
          {/* Category */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground ">
            <div className={`py-0.5 gap-2 flex items-center justify-start text-muted-foreground rounded-sm capitalize`}>
              {getCategoryIcon(budget.category?.name || '')}
              {budget.category?.name || '━'}
            </div>
          </td>
          {/* Estimated Amount */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={budget.estimated_amount?.toLocaleString('id-ID') || "━"}
          >
            Rp. {budget.estimated_amount?.toLocaleString('id-ID') || "━"}
          </td>
          {/* Total Paid */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={budget.total_paid?.toLocaleString('id-ID') || ""}
          >
            Rp. {budget.total_paid?.toLocaleString('id-ID') || "━"}
          </td>
          {/* Remaining Amount */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={budget.remaining_amount?.toLocaleString('id-ID') || "━"}
          >
            Rp. {budget.remaining_amount?.toLocaleString('id-ID') || "━"}
          </td>
          {/* Notes */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={budget.notes || ""}
          >
            {budget.notes || "━"}
          </td>
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className="space-x-2">
              {/* Edit Budget Button */}
              <Button
                variant="outline"
                size="sm"
                className="hover:text-orange-500 text-muted-foreground cursor-pointer"
                onClick={() => handleEditBudgetForm(budget)}
                title="edit Budget"
              >
                <PenBoxIcon />
              </Button>
              {/* Delete Budget Button */}
              <Button
                variant="outline"
                size="sm"
                className="hover:text-destructive text-muted-foreground cursor-pointer"
                onClick={() => handleDelete(Number(budget.budget_id))}
                title="Hapus Budget"
              >
                <Trash2Icon />
              </Button>
              {/* Expenses Payment Button */}
              <Button
                variant="outline"
                size="sm"
                className={`cursor-pointer transition-colors ${expandedBudgetIds.includes(Number(budget.budget_id))
                  ? "border-primary text-primary bg-primary/5"
                  : "text-muted-foreground hover:text-accent"
                  }`}
                onClick={() => togglePayment(Number(budget.budget_id))}
                title="Lihat Pembayaran"
              >
                <div className="flex items-center">
                  <DollarSign className="size-4" />
                  <span className="ml-1.5 font-medium">Pembayaran</span>
                  <i
                    className={`fa-solid fa-angle-right ml-2 text-xs transition-transform duration-200 ${expandedBudgetIds.includes(Number(budget.budget_id)) ? "rotate-90" : ""
                      }`}
                  />
                </div>
              </Button>
            </div>
          </td>
        </tr>
        <DropdownExpense
          budget={budget}
          isExpanded={expandedBudgetIds.includes(
            Number(budget.budget_id))
          }
        />
      </>
    )
  }

  return (
    <>
      {budgets.length > 0 ? (
        budgets.map((budget) => {
          return tableBudgetContent(
            { budget, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Budget.
          </td>
        </tr>
      )}
    </>
  );
}