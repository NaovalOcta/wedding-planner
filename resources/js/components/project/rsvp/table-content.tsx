import { Button } from "@/components/ui/button";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon, Undo2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { Fragment } from "react/jsx-runtime";
import { RsvpTableContentProps, SingleRsvpTableContentProps } from "@/types/project/table-content";
import { rsvpAttendanceStatus, RsvpItem } from "@/types/project/rsvp";
import RsvpForm from "./rsvp-form";
import { guestDummy } from "@/dummy_data/guest";
import { guestRelationship } from "@/types/project/guest";
import { Badge } from "@/components/ui/badge";

export default function RsvpTableContent({ rsvps, selectedIds, toggleSelect }: RsvpTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Dummy Data
  const guestDatabase = guestDummy;

  // Handle Edit Rsvp Form with Drawer
  const handleEditRsvpForm = (rsvp: RsvpItem): void => {
    open<RsvpItem>({
      title: guestDatabase[rsvp.guest_id].name,
      description: "Silahkan isi dan ubah data dibawah ini untuk mengubah data RSVP",
      render: ({ close }) => (
        <RsvpForm
          close={close}
          rsvp={rsvp}
        />
      )
    })
  }

  /**
   * Format Date to Indonesia Date format
   * Example: 09 Jan 2026
   */
  const handleDateFormat = (date: Date) => {
    return date.toLocaleDateString("id-ID", {
      year: "numeric",
      month: "short",
      day: "numeric",
    })
  }

  /**
   * Get Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "w-full px-5 text-white text-xs";

    switch (status) {
      case 'pending':
        return <Badge className={`${baseBadgeStyle} bg-orange-500 capitalize`}>{status}</Badge>;
      case 'confirmed':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'absent':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
    }
  };

  /**
   * Handle Delete RSVP
   */
  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  const tableRsvpContent = (
    { rsvp, selectedIds, toggleSelect }: SingleRsvpTableContentProps
  ) => {
    return (
      <Fragment key={rsvp.rsvp_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Empty Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(rsvp.guest_id))}
              onChange={() => toggleSelect(Number(rsvp.guest_id))}
            />
          </td>
          {/* Name */}
          <td className="group truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="flex flex-col item-start truncate">
                {guestDatabase[rsvp.guest_id].name}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditRsvpForm(rsvp)}
                  title="Edit RSVP"
                >
                  <Pencil className="size-4.5" />
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(rsvp.rsvp_id)}
                  title="Hapus RSVP"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Attendances Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            {getStatusBadge(rsvp.attendance_status || rsvpAttendanceStatus[1])}
          </td>

          {/* Phone Number */}
          <td className="truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {guestDatabase[rsvp.guest_id].guest_contact.phone_number || ""}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {rsvp.created_at
                  ? handleDateFormat(rsvp.created_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>
        </tr>
      </Fragment>
    )
  }

  return (
    <>
      {rsvps.length > 0 ? (
        rsvps.map((rsvp) => {
          return tableRsvpContent(
            { rsvp, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={7}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data RSVP.
          </td>
        </tr>
      )}
    </>
  );
}