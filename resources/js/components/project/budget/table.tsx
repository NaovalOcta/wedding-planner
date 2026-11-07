import { Input } from "@/components/ui/input";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import BudgetTableContent from "./table-content";
import { BudgetArrayItemProps } from "@/types/project/budget";

export default function BudgetTable({ budgets }: BudgetArrayItemProps) {
  // State to save Budget ID
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  // Get all Budget ID
  const allBudgetIds = (budgets ?? []).map((t) => Number(t.budget_id));
  // Total Budget count
  const totalBudgetCount = allBudgetIds.length;
  const allChecked = totalBudgetCount > 0 && selectedIds.length === totalBudgetCount;
  // Toggle Select Function (One by One)
  const toggleSelect = (id: number) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]
    );
  };
  // Select All / Deselect All Function
  const handleSelectAll = (checked: boolean) => {
    setSelectedIds(checked ? allBudgetIds : []);
  };

  // Handle Bulk Delete
  const handleBulkDelete = async () => {
    if (selectedIds.length === 0) return;
    if (!window.confirm(`Hapus ${selectedIds.length} Budget terpilih?`)) return;

    /**
     * TODO: Add Delete Routing / API Call
     */
  };

  return (
    <>
      {/* Toolbar */}
      <div className={`fixed inset-x-0 -bottom-2 flex justify-center z-50 transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}>
        {/* Selected Item Delete Button (Bulk Delete Button) */}
        <div className={`w-auto p-2 gap-3 flex items-center justify-center bg-primary rounded-md border-2 border-border ${selectedIds.length > 0 ? "" : "invisible"}`}>
          {/* Delete Budget - Button */}
          <Button
            variant="outline"
            size="sm"
            onClick={handleBulkDelete}
            asChild
          >
            <div>
              <i className="fa-solid fa-trash mr-2"></i>
              Delete {selectedIds.length} item
            </div>
          </Button>
          {/* Select All Budget - Button */}
          <Button
            variant="outline"
            size="sm"
            onClick={() => handleSelectAll(!allChecked)}
            asChild
          >
            {allChecked ?
              <div>
                <i className="fa-solid fa-square mr-2"></i>
                Deselect All
              </div>
              :
              <div>
                <i className="fa-solid fa-square-check mr-2"></i>
                Select All
              </div>
            }
          </Button>
        </div>
      </div>
      <div className="w-full overflow-hidden rounded-md border-2 border-border bg-card shadow-sm dark:border-sidebar-border">
        <div className="overflow-x-auto">
          {/* Main Table */}
          <table className="w-full table-auto text-left text-sm text-foreground">
            {/* Header Tabel */}
            <thead className="border-b border-border bg-muted/50 text-xs uppercase text-muted-foreground">
              <tr className="divide-x divide-border">
                {/*  */}
                <th className="w-15 px-5 py-3.5 font-semibold">
                  <Input
                    type="checkbox"
                    className="max-w-4 h-4 accent-primary cursor-pointer"
                    checked={allChecked}
                    onChange={e => handleSelectAll(e.target.checked)}
                  />
                </th>
                {/* Budget Name */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-50 w-50 px-5 py-3.5">
                    Budget Name
                  </div>
                </th>
                {/* Category */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 max-w-55 px-5 py-3.5">
                    Category
                  </div>
                </th>
                {/* Estimation Amount */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 px-5 py-3.5">
                    Estimation Amount
                  </div>
                </th>
                {/* Total Paid */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 px-5 py-3.5">
                    Total Paid
                  </div>
                </th>
                {/* Remaining Amount */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 px-5 py-3.5">
                    Remaining Amount
                  </div>
                </th>
                {/* Notes */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 px-5 py-3.5">
                    Notes
                  </div>
                </th>
                {/* Action */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-70 w-70 px-5 py-3.5">
                    Action
                  </div>
                </th>
              </tr>
            </thead>
            <tbody className="divide-x divide-y divide-border">
              <BudgetTableContent
                budgets={budgets}
                selectedIds={selectedIds}
                toggleSelect={toggleSelect}
              />
            </tbody>
          </table>
        </div>
      </div>
    </>
  );
}