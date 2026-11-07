import VendorTableContent from "./table-content";
import { Input } from "@/components/ui/input";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import { RsvpArrayProps } from "@/types/project/rsvp";
import RsvpTableContent from "./table-content";

export default function RsvpTable({ rsvps }: RsvpArrayProps) {
  // State to save Rsvp ID
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  // Get all Rsvp ID
  const allRsvpIds = (rsvps ?? [])
    .map((rsvp) => Number(
      rsvp.rsvp_id
    ));
  // Total Rsvp count
  const totalRsvpCount = allRsvpIds.length;
  // Check if all Rsvp is checked
  const allChecked = totalRsvpCount > 0 && selectedIds.length === totalRsvpCount;
  // Toggle Select Function (One by One)
  const toggleSelect = (id: number) => {
    setSelectedIds((prev) =>
      prev.includes(id)
        ? prev.filter((i) => i !== id)
        : [...prev, id]
    );
  };
  // Select All / Deselect All Function
  const handleSelectAll = (checked: boolean) => {
    setSelectedIds(checked ? allRsvpIds : []);
  };

  // Handle Bulk Delete
  const handleBulkDelete = async () => {
    if (selectedIds.length === 0) return;
    if (!window.confirm(`Hapus ${selectedIds.length} RSVP terpilih?`)) return;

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
          {/* Delete Rsvp - Button */}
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
          {/* Select or Deselect All Rsvp - Button */}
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
                {/* Empty Checkbox */}
                <th className="w-15 px-5 py-3.5 font-semibold">
                  <Input
                    type="checkbox"
                    className="max-w-4 h-4 accent-primary cursor-pointer"
                    checked={allChecked}
                    onChange={e => handleSelectAll(e.target.checked)}
                  />
                </th>

                {/* Name */}
                <th className="w-full p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-70 w-70 px-5 py-3.5">
                    Guest Name
                  </div>
                </th>

                {/* Attendance Status */}
                <th className="max-w-55 p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-43 px-5 py-3.5">
                    Attendance Status
                  </div>
                </th>

                {/* Phone Number */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-35 w-35 px-5 py-3.5">
                    Phone Number
                  </div>
                </th>

                {/* Date Created */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Created Date
                  </div>
                </th>
              </tr>
            </thead>
            <tbody className="divide-x divide-y divide-border">
              <RsvpTableContent
                rsvps={rsvps || []}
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