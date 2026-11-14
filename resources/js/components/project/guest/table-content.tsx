import { Button } from "@/components/ui/button";
import { Pencil, Trash2Icon, Undo2Icon, RefreshCw } from "lucide-react";
import { Input } from "@/components/ui/input";
import { Link } from "@inertiajs/react";
import { Fragment } from "react/jsx-runtime";
import { GuestManagementRow } from "@/types/project/guest";
import { GuestTableContentProps, SingleGuestTableContentProps } from "@/types/project/table-content";
import { guestRoute } from "@/lib/guest-route";
import { formatIndonesiaDate, stateColor, stateLabel } from "@/lib/guest-display";

export default function GuestTableContent({ guests, selectedIds, toggleSelect, showTemplate, actions }: GuestTableContentProps) {
  const tableGuestContent = (
    { guest, selectedIds, toggleSelect, showTemplate, actions }: SingleGuestTableContentProps
  ) => {
    const email = guest.email ?? null;
    const notes = guest.notes ?? null;

    return (
      <Fragment key={guest.id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(guest.id)}
              onChange={() => toggleSelect(guest.id)}
              aria-label={`Pilih ${guest.name}`}
            />
          </td>
          {/* Name */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold">
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="flex flex-col item-start truncate">
                <Link
                  href={guestRoute(showTemplate, guest.id)}
                  className="hover:text-accent focus-visible:outline-accent focus-visible:outline focus-visible:outline-2 rounded-sm"
                >
                  {guest.name}
                </Link>
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Name */}
                {guest.capabilities.correctName && (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible group-focus-within:visible focus-visible:visible hover:text-accent text-muted-foreground cursor-pointer"
                    onClick={() => actions.onEdit(guest)}
                    title="Ubah nama Guest"
                    aria-label={`Ubah nama ${guest.name}`}
                  >
                    <Pencil className="size-4.5" />
                  </Button>
                )}
                {guest.capabilities.restore ? (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible group-focus-within:visible focus-visible:visible hover:text-green-500 text-muted-foreground cursor-pointer"
                    onClick={() => actions.onRestore(guest)}
                    title="Kembalikan Guest"
                    aria-label={`Kembalikan ${guest.name}`}
                  >
                    <Undo2Icon className="size-4.5" />
                  </Button>
                ) : guest.capabilities.remove ? (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible group-focus-within:visible focus-visible:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                    onClick={() => actions.onRemove(guest)}
                    title="Hapus Guest"
                    aria-label={`Hapus ${guest.name}`}
                  >
                    <Trash2Icon className="size-4.5" />
                  </Button>
                ) : null}
                {guest.capabilities.reissue && (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible group-focus-within:visible focus-visible:visible hover:text-amber-600 text-muted-foreground cursor-pointer"
                    onClick={() => actions.onReissue(guest)}
                    title="Terbitkan ulang grant konfirmasi"
                    aria-label={`Terbitkan ulang grant ${guest.name}`}
                  >
                    <RefreshCw className="size-4.5" />
                  </Button>
                )}
              </div>
            </div>
          </td>

          {/* Relationship */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            {guest.relationship ? (
              <div className="py-0.5 gap-2 flex items-center justify-center text-white bg-accent rounded-sm border border-border shadow-sm capitalize">
                {guest.relationship}
              </div>
            ) : (
              <span className="text-muted-foreground">—</span>
            )}
          </td>

          {/* Email (Owner-only; absent for members) */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {email ?? '—'}
          </td>

          {/* Phone Number */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {guest.phone ?? '—'}
          </td>

          {/* Guest State */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white ${stateColor(guest.state)} rounded-sm border border-border shadow-sm`}>
              {stateLabel(guest.state)}
            </div>
          </td>

          {/* Notes (Owner-only; absent for members) */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {notes ?? '—'}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" aria-hidden="true" />
              <span>{formatIndonesiaDate(guest.created_at)}</span>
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
            { guest, selectedIds, toggleSelect, showTemplate, actions }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={8}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Guest.
          </td>
        </tr>
      )}
    </>
  );
}
