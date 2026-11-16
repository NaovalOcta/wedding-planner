import { Button } from "@/components/ui/button";
import { SingleAppointmentTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { Fragment } from "react/jsx-runtime";
import { AppointmentTableContentProps } from "@/types/project/table-content";
import { AppointmentItem } from "@/types/project/appointment";
import AppointmentForm from "./appointment-form";
import { Badge } from "@/components/ui/badge";

export default function AppointmentTableContent({ appointments, selectedIds, toggleSelect }: AppointmentTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  /**
   * Get Wedding Status Badge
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
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Edit Appointment Form with Drawer
  const handleEditAppointmentForm = (appointment: AppointmentItem): void => {
    open<AppointmentItem>({
      title: appointment.title,
      description: "Silahkan isi dan ubah data dibawah ini untuk mengubah data Appointment",
      render: ({ close }) => (
        <AppointmentForm
          close={close}
          appointment={appointment}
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

  const tableAppointmentContent = (
    { appointment, selectedIds, toggleSelect }: SingleAppointmentTableContentProps
  ) => {
    return (
      <Fragment key={appointment.appointment_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Empty Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(appointment.appointment_id))}
              onChange={() => toggleSelect(Number(appointment.appointment_id))}
            />
          </td>
          {/* Appointment Title */}
          <td className="group max-w-40 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              {/* Title */}
              <div className="truncate flex flex-col item-start">
                {appointment.title}
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditAppointmentForm(appointment)}
                  title="Edit Appointment"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(appointment.appointment_id)}
                  title="Hapus Appointment"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Description */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {appointment.description || "-"}
          </td>

          {/* Start Date */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {appointment.start_at
                  ? handleDateFormat(appointment.start_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Start Time */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-clock fa-fw text-xs" />
              <span>
                {appointment.start_time || "-:-"}
              </span>
            </div>
          </td>

          {/* Duration */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {appointment.duration === 0 ? "-" : appointment.duration + " menit"}
          </td>

          {/* Status */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            {getStatusBadge(appointment.status || "planned")}
          </td>

          {/* Location */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {appointment.location || "-"}
          </td>

          {/* Reminder */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground capitalize">
            {appointment.reminder_preset || "None"}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {appointment.created_at
                  ? handleDateFormat(appointment.created_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Updated At */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {appointment.updated_at
                  ? handleDateFormat(appointment.updated_at)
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
      {appointments.length > 0 ? (
        appointments.map((appointment) => {
          return tableAppointmentContent(
            { appointment, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={11}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Appointment.
          </td>
        </tr>
      )}
    </>
  );
}