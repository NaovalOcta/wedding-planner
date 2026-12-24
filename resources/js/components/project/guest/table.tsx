import GuestTableContent from "./table-content";
import { Input } from "@/components/ui/input";
import { GuestManagementRow } from "@/types/project/guest";
import { GuestTableActions } from "@/types/project/table-content";

export type GuestTableProps = {
  guests: GuestManagementRow[];
  selectedIds: string[];
  onToggle: (guestId: string) => void;
  onToggleAll: (checked: boolean) => void;
  showTemplate: string;
  actions: GuestTableActions;
};

export default function GuestTable({ guests, selectedIds, onToggle, onToggleAll, showTemplate, actions }: GuestTableProps) {
  const allGuestIds = guests.map((guest) => guest.id);
  const allChecked = guests.length > 0 && allGuestIds.every((id) => selectedIds.includes(id));

  return (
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
                  onChange={e => onToggleAll(e.target.checked)}
                  aria-label="Pilih semua tamu di halaman ini"
                />
              </th>

              {/* Name */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-80 w-80 px-5 py-3.5">
                  Guest Name
                </div>
              </th>

              {/* Relationship */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                  Relationship
                </div>
              </th>

              {/* Email */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Email
                </div>
              </th>

              {/* Phone Number */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Phone Number
                </div>
              </th>

              {/* Guest State */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Status Guest
                </div>
              </th>

              {/* Notes */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Notes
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
            <GuestTableContent
              guests={guests || []}
              selectedIds={selectedIds}
              toggleSelect={onToggle}
              showTemplate={showTemplate}
              actions={actions}
            />
          </tbody>
        </table>
      </div>
    </div>
  );
}
