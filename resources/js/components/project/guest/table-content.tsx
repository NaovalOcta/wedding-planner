import { Button } from "@/components/ui/button";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon, Undo2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { Fragment } from "react/jsx-runtime";
import { GuestItem, guestRelationship } from "@/types/project/guest";
import GuestForm from "./guest-form";
import { GuestTableContentProps, SingleGuestTableContentProps } from "@/types/project/table-content";

export default function GuestTableContent({ guests, selectedIds, toggleSelect }: GuestTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Edit Guest Form with Drawer
  const handleEditGuestForm = (guest: GuestItem): void => {
    open<GuestItem>({
      title: guest.name,
      description: "Silahkan isi dan ubah data dibawah ini untuk mengubah data Guest",
      render: ({ close }) => (
        <GuestForm
          close={close}
          guest={guest}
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

  const handleSoftDelete = (guest_id: number): void => {
    if (window.confirm("Apakah anda yakin ingin menghapus data ini?")) {
    }
    // TODO: Panggil fungsi soft delete
  }

  const handleRestore = (guest_id: number): void => {
    if (window.confirm("Apakah anda yakin ingin mengembalikan data ini?")) {
    }
    // TODO: Panggil fungsi restore
  }

  const tableGuestContent = (
    { guest, selectedIds, toggleSelect }: SingleGuestTableContentProps
  ) => {
    return (
      <Fragment key={guest.guest_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Empty Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(guest.guest_id))}
              onChange={() => toggleSelect(Number(guest.guest_id))}
            />
          </td>
          {/* Name */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="flex flex-col item-start truncate">
                {guest.name}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditGuestForm(guest)}
                  title="Edit Guest"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {guest.removed_at
                  ? (
                    <Button
                      variant="outline"
                      size="sm"
                      className="invisible group-hover:visible hover:text-green-500 text-muted-foreground cursor-pointer"
                      onClick={() => handleRestore(guest.guest_id)}
                      title="Kembalikan Guest"
                    >
                      <Undo2Icon className="size-4.5" />
                    </Button>
                  )
                  : (
                    <Button
                      variant="outline"
                      size="sm"
                      className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                      onClick={() => handleSoftDelete(guest.guest_id)}
                      title="Hapus Guest"
                    >
                      <Trash2Icon className="size-4.5" />
                    </Button>
                  )
                }
              </div>
            </div>
          </td>

          {/* Relationship */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white bg-accent rounded-sm border border-border shadow-sm capitalize`}>
              {guest.relationship || guestRelationship[0]}
            </div>
          </td>

          {/* Email */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {guest.guest_contact.email || ""}
          </td>

          {/* Phone Number */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {guest.guest_contact.phone_number || ""}
          </td>

          {/* Notes */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {guest.notes || "-"}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {guest.created_at
                  ? handleDateFormat(guest.created_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Updated At */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {guest.updated_at
                  ? handleDateFormat(guest.updated_at)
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
      {guests.length > 0 ? (
        guests.map((guest) => {
          return tableGuestContent(
            { guest, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Guest.
          </td>
        </tr>
      )}
    </>
  );
}