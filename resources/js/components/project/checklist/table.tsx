import { ChecklistArrayProps } from "@/types/project/checklist";
import TableContent from "./table-content";
import { Input } from "@/components/ui/input";
import { useState } from "react";
import { Button } from "@/components/ui/button";

export default function ChecklistTable({ checklists }: ChecklistArrayProps) {
  // State to save checklist ID
  const [selectedIds, setSelectedIds] = useState<number[]>([]);

  // Toggle select checklist (add / remove)
  const toggleSelect = (id: number) => {
    setSelectedIds(prev =>
      prev.includes(id) ? prev.filter(i => i !== id) : [...prev, id]
    );
  };

  // Select All Checklist
  const allTaskIds = checklists
    .flatMap(c => (c.tasks ?? []))
    .map(t => Number(t.task_id));

  // Handle Select All Checklist
  const handleSelectAll = (checked: boolean) => {
    setSelectedIds(checked ? allTaskIds : []);
  };

  // Total Task Count
  const totalTaskCount = allTaskIds.length;
  const allChecked = selectedIds.length === totalTaskCount && totalTaskCount > 0;

  // Handle Bulk Delete
  const handleBulkDelete = async () => {
    if (selectedIds.length === 0) return;
    if (!window.confirm(`Hapus ${selectedIds.length} checklist terpilih?`)) return;

    /**
     * TODO: Add Delete Routing
     */
  };

  return (
    <>
      {/* Toolbar */}
      <div className={`fixed inset-x-0 -bottom-2 flex justify-center z-50 transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}>
        {/* Selected Item Delete Button (Bulk Delete Button) */}
        <div className={`w-auto p-2 gap-3 flex items-center justify-center bg-primary rounded-md border-2 border-border ${selectedIds.length > 0 ? "" : "invisible"}`}>
          {/* Delete Checklist - Button */}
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
          {/* Select All Checklist - Button */}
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
                {/* Checkbox */}
                <th className="w-15 px-5 py-3.5 font-semibold">
                  <Input
                    type="checkbox"
                    className="max-w-4 h-4 accent-primary  cursor-pointer"
                    checked={allChecked}
                    onChange={e => handleSelectAll(e.target.checked)}
                  />
                </th>
                {/* Title */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-85 w-85 px-5 py-3.5">
                    Title
                  </div>
                </th>
                {/* Description */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-50 px-5 py-3.5">
                    Description
                  </div>
                </th>
                {/* Status */}
                <th className="max-w-55 p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Status
                  </div>
                </th>
                {/* Priority */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-30 px-5 py-3.5">
                    Priority
                  </div>
                </th>
                {/* Created Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Created Date
                  </div>
                </th>
                {/* Due Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Due Date
                  </div>
                </th>
                {/* Completed Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Completed Date
                  </div>
                </th>
              </tr>
            </thead>
            {/* Tabel Body Content */}
            <tbody className="divide-x divide-y divide-border">
              <TableContent
                checklists={checklists}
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