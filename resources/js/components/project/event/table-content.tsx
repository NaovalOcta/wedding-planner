import { Button } from "@/components/ui/button";
import { Link, usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { Fragment } from "react/jsx-runtime";
import { EventTableContentProps, SingleEventTableContentProps } from "@/types/project/table-content";
import { EventItem } from "@/types/project/event";
import EventForm from "./event-form";
import { rundown as event_rundown } from "@/routes/project/event";
import { Badge } from "@/components/ui/badge";

export default function EventTableContent({ events, selectedIds, toggleSelect }: EventTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  /**
   * Get Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "w-full px-5 text-white text-xs";

    switch (status) {
      case 'pending':
        return <Badge className={`${baseBadgeStyle} bg-orange-500 capitalize`}>{status}</Badge>;
      case 'finished':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'canceled':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
    }
  };

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah Anda yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Edit  Event Form with Drawer
  const handleEditEventForm = (event: EventItem): void => {
    open<EventItem>({
      title: event.title,
      description: "Silahkan isi dan ubah data dibawah ini untuk mengubah data Event",
      render: ({ close }) => (
        <EventForm
          close={close}
          event={event}
        />
      )
    })
  }

  /**
   * Format DateTimeLocal to Date format
   * Example: 29 Okt 2027
   */
  const handleDateFormat = (date: Date): string => {
    return date.toLocaleDateString("id-ID", {
      year: "numeric",
      month: "short",
      day: "numeric",
    })
  };

  /**
   * Format DateTimeLocal to Time format
   * Example: 10:00
   */
  const handleTimeFormat = (date: Date): string => {
    const pad = (num: number) => String(num).padStart(2, '0');
    const hours = pad(date.getHours());
    const minutes = pad(date.getMinutes());

    return `${hours}:${minutes}`;
  };

  const tableEventContent = (
    { event, selectedIds, toggleSelect }: SingleEventTableContentProps
  ) => {
    return (
      <Fragment key={event.event_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Empty Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(event.event_id))}
              onChange={() => toggleSelect(Number(event.event_id))}
            />
          </td>
          {/* Event Title */}
          <td className="group max-w-40 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              {/* Title */}
              <Link title="Buka Daftar Event Rundown" href={
                isAdmin
                  ? event_rundown({
                    role: "admin",
                    id: 1,
                    event_id: Number(event.event_id)
                  })
                  : event_rundown({
                    role: "member",
                    id: 1,
                    event_id: Number(event.event_id)
                  })
              }>
                <div className="truncate flex flex-col item-start hover:text-accent cursor-pointer">
                  {event.title}
                </div>
              </Link>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditEventForm(event)}
                  title="Edit Event"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(event.event_id)}
                  title="Hapus Event"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Description */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {event.description || ""}
          </td>

          {/* Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.start_at && event.end_at
                  ? handleDateFormat(event.start_at) + " - " + handleDateFormat(event.end_at)
                  : "-"}
              </span>
            </div>
          </td>

          {/* Time */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.start_at && event.end_at
                  ? handleTimeFormat(event.start_at) + " - " + handleTimeFormat(event.end_at)
                  : "-"}
              </span>
            </div>
          </td>

          {/* Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            {getStatusBadge(event.status || "pending")}
          </td>

          {/* Location */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {event.location || ""}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.created_at
                  ? handleDateFormat(event.created_at)
                  : "-"}
              </span>
            </div>
          </td>

          {/* Updated At */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.updated_at
                  ? handleDateFormat(event.updated_at)
                  : "-"}
              </span>
            </div>
          </td>
        </tr>
      </Fragment>
    )
  }

  return (
    <>
      {events.length > 0 ? (
        events.map((event) => {
          return tableEventContent(
            { event, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={9}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Event.
          </td>
        </tr>
      )}
    </>
  );
}