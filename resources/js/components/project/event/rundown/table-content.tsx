import { Button } from "@/components/ui/button";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { EventRundownTableContentProps, SingleEventRundownTableContentProps } from "@/types/project/table-content";
import { EventRundownItem } from "@/types/project/event_rundown";
import EventRundownForm from "./rundown-form";

export default function EventRundownTableContent({ eventRundowns, selectedIds, toggleSelect }: EventRundownTableContentProps) {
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

  // Handle Edit Rundown Form with Drawer
  const handleEditRundownForm = (eventRundown: EventRundownItem): void => {
    open<EventRundownItem>({
      title: eventRundown.activity_name,
      description: "Silahkan ubah data dibawah ini untuk mengedit Rundown Event",
      render: ({ close }) => (
        <EventRundownForm
          close={close}
          eventRundown={eventRundown}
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

  const tableEventRundownContent = (
    { eventRundown, selectedIds, toggleSelect }: SingleEventRundownTableContentProps
  ) => {
    return (
      <>
        {/* Rundown Row */}
        <tr
          key={eventRundown.id}
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(eventRundown.id))}
              onChange={() => toggleSelect(Number(eventRundown.id))}
            />
          </td>
          {/* Event Rundown Activity Name */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              {/* Activity Name */}
              <div className="flex flex-col item-start truncate">
                {eventRundown.activity_name}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditRundownForm(eventRundown)}
                  title="Edit Event Rundown"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(eventRundown.id)}
                  title="Hapus Event Rundown"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Description */}
          <td className="max-w-80 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {eventRundown.description}
          </td>

          {/* Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {eventRundown.start_at && eventRundown.end_at
                  ? handleDateFormat(eventRundown.start_at) + " - " + handleDateFormat(eventRundown.end_at)
                  : "-"}
              </span>
            </div>
          </td>

          {/* Time */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {eventRundown.start_at && eventRundown.end_at
                  ? handleTimeFormat(eventRundown.start_at) + " - " + handleTimeFormat(eventRundown.end_at)
                  : "-"}
              </span>
            </div>
          </td>

          {/* Created Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{eventRundown.created_at ? handleDateFormat(eventRundown.created_at) : "━"}</span>
            </div>
          </td>

          {/* Updated Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>{eventRundown.updated_at ? handleDateFormat(eventRundown.updated_at) : "━"}</span>
            </div>
          </td>
        </tr>
      </>
    )
  }

  return (
    <>
      {eventRundowns.length > 0 ? (
        eventRundowns.map((eventRundown) => {
          return tableEventRundownContent(
            { eventRundown, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Event Rundown.
          </td>
        </tr>
      )}
    </>
  );
}