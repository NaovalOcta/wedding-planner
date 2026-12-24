import { Button } from "@/components/ui/button";
import { Pencil } from "lucide-react";
import { Fragment } from "react/jsx-runtime";
import { RsvpManagementRow } from "@/types/project/rsvp";
import { RsvpTableContentProps, SingleRsvpTableContentProps } from "@/types/project/table-content";
import { attendanceColor, attendanceLabel, formatIndonesiaDate } from "@/lib/guest-display";

export default function RsvpTableContent({ rsvps, actions }: RsvpTableContentProps) {
  const tableRsvpContent = (
    { rsvp, actions }: SingleRsvpTableContentProps
  ) => {
    return (
      <Fragment key={rsvp.rsvp_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Name */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold">
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="flex flex-col item-start truncate">
                {rsvp.guest_name}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Override Button */}
                {rsvp.capabilities.overrideRsvp && (
                  <Button
                    variant="outline"
                    size="sm"
                    className="invisible group-hover:visible group-focus-within:visible focus-visible:visible hover:text-accent text-muted-foreground cursor-pointer"
                    onClick={() => actions.onOverride(rsvp)}
                    title="Override RSVP"
                    aria-label={`Override RSVP ${rsvp.guest_name}`}
                  >
                    <Pencil className="size-4.5" />
                  </Button>
                )}
              </div>
            </div>
          </td>

          {/* Attendance Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white ${attendanceColor(rsvp.attendance_status)} rounded-sm border border-border shadow-sm`}>
              {attendanceLabel(rsvp.attendance_status)}
            </div>
          </td>

          {/* Confirmed Pax */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-center text-muted-foreground">
            {rsvp.pax_confirmed ?? '—'}
          </td>

          {/* Phone Number */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {rsvp.phone ?? '—'}
          </td>

          {/* Response Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" aria-hidden="true" />
              <span>{formatIndonesiaDate(rsvp.responded_at)}</span>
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
            { rsvp, actions }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={5}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data RSVP.
          </td>
        </tr>
      )}
    </>
  );
}
