import RsvpTableContent from "./table-content";
import { RsvpManagementRow } from "@/types/project/rsvp";
import { RsvpTableActions } from "@/types/project/table-content";

export type RsvpTableProps = {
  rsvps: RsvpManagementRow[];
  actions: RsvpTableActions;
};

export default function RsvpTable({ rsvps, actions }: RsvpTableProps) {
  return (
    <div className="w-full overflow-hidden rounded-md border-2 border-border bg-card shadow-sm dark:border-sidebar-border">
      <div className="overflow-x-auto">
        {/* Main Table */}
        <table className="w-full table-auto text-left text-sm text-foreground">
          {/* Header Tabel */}
          <thead className="border-b border-border bg-muted/50 text-xs uppercase text-muted-foreground">
            <tr className="divide-x divide-border">
              {/* Name */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-80 w-80 px-5 py-3.5">
                  Guest Name
                </div>
              </th>

              {/* Attendance Status */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-45 w-45 px-5 py-3.5">
                  Status Kehadiran
                </div>
              </th>

              {/* Confirmed Pax */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Jumlah Pax
                </div>
              </th>

              {/* Phone Number */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-30 w-45 px-5 py-3.5">
                  Phone Number
                </div>
              </th>

              {/* Response Date */}
              <th className="p-0 font-semibold">
                <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-40 px-5 py-3.5">
                  Tanggal Respons
                </div>
              </th>
            </tr>
          </thead>
          <tbody className="divide-x divide-y divide-border">
            <RsvpTableContent
              rsvps={rsvps || []}
              actions={actions}
            />
          </tbody>
        </table>
      </div>
    </div>
  );
}
