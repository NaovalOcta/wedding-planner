import { Input } from "@/components/ui/input";
import { useState } from "react";
import { Button } from "@/components/ui/button";
import EventRundownTableContent from "./table-content";
import { eventRundownDummy } from "@/dummy_data/event_rundown";
import { EventProps } from "@/types/project/event";

export default function EventRundownTable({ event }: EventProps) {
  // State to save Event Rundown ID
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  // Get all Event Rundown ID
  const allEventRundownIds = (event.eventRundown ?? []).map((eventRundown) => Number(eventRundown.id));
  // Total Event Rundown count
  const totalEventRundownCount = allEventRundownIds.length;
  const allChecked = totalEventRundownCount > 0 && selectedIds.length === totalEventRundownCount;
  // Toggle Select Function (One by One)
  const toggleSelect = (id: number) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]
    );
  };
  // Select All / Deselect All Function
  const handleSelectAll = (checked: boolean) => {
    setSelectedIds(checked ? allEventRundownIds : []);
  };

  // Handle Bulk Delete
  const handleBulkDelete = async () => {
    if (selectedIds.length === 0) return;
    if (!window.confirm(`Hapus ${selectedIds.length} event rundown terpilih?`)) return;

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
          {/* Delete Event Rundown - Button */}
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
          {/* Select All Event Rundown - Button */}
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
                    className="max-w-4 h-4 accent-primary cursor-pointer"
                    checked={allChecked}
                    onChange={e => handleSelectAll(e.target.checked)}
                  />
                </th>

                {/* Activity Name */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-80 w-80 px-5 py-3.5">
                    Activity Name
                  </div>
                </th>

                {/* Description */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-80 w-80 px-5 py-3.5">
                    Description
                  </div>
                </th>

                {/* Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Date
                  </div>
                </th>

                {/* Time */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Time
                  </div>
                </th>

                {/* Created Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Created Date
                  </div>
                </th>

                {/* Updated Date */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                    Updated Date
                  </div>
                </th>
              </tr>
            </thead>
            <tbody className="divide-x divide-y divide-border">
              <EventRundownTableContent
                eventRundowns={eventRundownDummy || []}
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