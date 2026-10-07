import { Button } from "@/components/ui/button";
import { BudgetTableContentProps, SingleBudgetTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { PanelLeftOpen } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import BudgetForm from "@/pages/project/budget/budget-form";
import { BudgetItem } from "@/types/project/budget";

export default function BudgetTableContent({ budgets, selectedIds, toggleSelect }: BudgetTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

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

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Open Budget Form with Drawer
  const handleOpenBudgetForm = (budget: BudgetItem): void => {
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

  // Handle Open Budget Form with Drawer
  const handleCreateBudgetForm = (): void => {
    open<BudgetItem>({
      title: 'Create New Budget',
      description: 'Silahkan lengkapi data dibawah untuk membuat budget baru',
      render: ({ close }) => (
        <BudgetForm
          close={close}
        />
      )
    })
  }

  const tableBudgetContent = (
    { budget, selectedIds, toggleSelect }: SingleBudgetTableContentProps
  ) => {
    return (
      <>
        {/* Row Budget */}
        <tr
          key={budget.budget_id}
          className={
            `divide-x divide-border transition-colors hover:bg-muted/30`}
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
            className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer"
            title={budget.name}
          >
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="gap-1 flex items-center">
                {/* Title & Amount of Budget */}
                <div className="flex flex-col item-start">
                  {budget.name}
                </div>
              </div>
              <div className="gap-2 flex flex-row">
                {/* Open Budget */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleOpenBudgetForm(budget)}
                  title="Open Budget"
                >
                  <PanelLeftOpen />
                </Button>
              </div>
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
          {/* Category */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground ">
            <div className={`py-0.5 gap-2 flex items-center justify-start text-muted-foreground rounded-sm capitalize`}>
              {getCategoryIcon(budget.category.name) || ''}
              {budget.category.name || '━'}
            </div>
          </td>
          {/* Notes */}
          <td
            className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground"
            title={budget.notes || ""}
          >
            {budget.notes || "━"}
          </td>
        </tr>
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