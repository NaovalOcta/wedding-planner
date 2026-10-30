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

export default function EventTableContent({ events, selectedIds, toggleSelect }: EventTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  // Used to color the tag
  const getStatusColor = (status: string) => {
    switch (status) {
      case 'pending':
        return 'bg-yellow-600';
      case 'planned':
        return 'bg-blue-500';
      case 'finished':
        return 'bg-emerald-600';
      case 'canceled':
      default:
        return 'bg-red-600';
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
   * Format Date to DatetimeLocal format
   * Example: 2027-10-29T10:00
   */
  const formatToDatetimeLocal = (date: Date): string => {
    if (!(date instanceof Date) || isNaN(date.getTime())) return "";

    const pad = (num: number) => String(num).padStart(2, '0');
    const year = date.getFullYear();
    const month = pad(date.getMonth() + 1);
    const day = pad(date.getDate());
    const hours = pad(date.getHours());
    const minutes = pad(date.getMinutes());

    return `${year}-${month}-${day}T${hours}:${minutes}`;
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
              <Link title="Buka Daftar Task" href={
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

          {/* Start Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.start_at
                  ? handleDateFormat(event.start_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* End Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {event.end_at
                  ? handleDateFormat(event.end_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white rounded-sm border border-border shadow-sm capitalize ${getStatusColor(event.status ?? "pending")}`}>
              {event.status || "pending"}
            </div>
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
                  : handleDateFormat(new Date())}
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