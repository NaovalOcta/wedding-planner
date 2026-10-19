import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { AppointmentItem, appointmentStatus } from "@/types/project/appointment";

type AppointmentFormProps = {
  close: () => void;
  appointment?: AppointmentItem
}

export default function AppointmentForm({
  close,
  appointment
}: AppointmentFormProps) {
  // Include Time toggle (default: true – keep the current behaviour)
  const [includeTime, setIncludeTime] = useState<boolean>(appointment?.reminder_enabled ?? false);
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      AppointmentItem,
      "appointment_id" | "created_at" | "updated_at"
    >
  >({
    title: "",
    description: "",
    start_at: new Date(),
    duration: 0,
    location: "",
    status: "pending",
    reminder_enabled: false,
    reminder_unit: "none"
  });

  /**
   * If appointment Exist -> Fill the data
   * If appointment Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      title: appointment?.title ?? "",
      description: appointment?.description ?? "",
      start_at: appointment?.start_at ?? new Date(),
      duration: appointment?.duration ?? 0,
      location: appointment?.location ?? "",
      status: appointment?.status ?? "pending",
      reminder_enabled: appointment?.reminder_enabled ?? false,
      reminder_unit: appointment?.reminder_unit ?? "none",
    });
  }, [appointment]);

  /**
   * If includeTime is false -> Set the start_at to 00:00:00 (Midnight)
   * This will only works if the includeTime is false
   */
  useEffect(() => {
    if (!includeTime) {
      const midnight = new Date(form.start_at);
      midnight.setHours(0, 0, 0, 0);
      setForm({ ...form, start_at: midnight });
    }
  }, [includeTime]);


  /**
   * Handle Numeric Input Reformat
   * Example: 10000 -> 10.000
   */
  const handleNumericFormatChange = (value: string) => {
    const raw = value.replace(/\./g, '');
    const numeric = raw ? Number(raw) : 0;
    return numeric;
  }

  /**
   * Get Reminder Option
   */
  const getReminderOptions = (isTimeIncluded: boolean) => {
    const reminderOption = [
      "none",
      "on day of event",
      ...(isTimeIncluded
        ? [
          "10 minutes before",
          "15 minutes before",
          "30 minutes before",
          "1 hour before",
          "2 hours before"
        ]
        : []),
      "1 day before",
      "2 days before",
      "1 week before",
      "2 weeks before"
    ] as const;

    return reminderOption;
  }

  return (
    <Form className="p-4 space-y-4 h-[calc(100vh-150px)] overflow-y-auto" onSubmit={(e) => e.preventDefault()}>
      {/* Title */}
      <div>
        <label htmlFor="title" className="block text-sm font-medium mb-1">
          Title <span className="text-red-500">*</span>
        </label>
        <Input
          id="title"
          name="title"
          type="text"
          value={form.title}
          onChange={
            (e) => setForm({
              ...form,
              title: e.target.value
            })
          }
          placeholder="Masukkan judul"
        />
      </div>
      {/* Description */}
      <div>
        <label htmlFor="description" className="block text-sm font-medium mb-1">
          Description
        </label>
        <Input
          id="description"
          name="description"
          type="text"
          value={form.description}
          onChange={
            (e) => setForm({
              ...form,
              description: e.target.value
            })
          }
          placeholder="Masukkan deskripsi"
        />
      </div>
      {/* Start Date */}
      <div>
        <label htmlFor="start_at" className="block text-sm font-medium mb-1">
          Start Date <span className="text-red-500">*</span>
        </label>
        <Input
          id="start_at"
          name="start_at"
          type="date"
          value={form.start_at.toISOString().split('T')[0]}
          onChange={(e) => setForm({
            ...form,
            start_at: new Date(e.target.value)
          })}
          placeholder="Masukkan tanggal mulai"
          className="cursor-pointer"
        />
        {/* Include Time toggle */}
        <div className="flex items-center space-x-2 my-2">
          <input
            type="checkbox"
            id="include_time"
            checked={includeTime}
            onChange={(e) => setIncludeTime(e.target.checked)}
            className="h-4 w-4 rounded border-gray-300 text-primary focus:ring-primary"
          />
          <label htmlFor="include_time" className="text-sm font-medium cursor-pointer">
            Include Time
          </label>
        </div>
      </div>
      {includeTime && (
        <div className="mt-2">
          <label htmlFor="start_time" className="block text-sm font-medium mb-1">
            Start Time
          </label>
          <Input
            id="start_time"
            name="start_time"
            type="time"
            value={form.start_at.toISOString().substring(11, 16)} // HH:mm
            onChange={(e) => {
              const [hours, minutes] = e.target.value.split(":");
              const newDate = new Date(form.start_at);
              newDate.setHours(parseInt(hours, 10), parseInt(minutes, 10));
              setForm({ ...form, start_at: newDate });
            }}
            className="cursor-pointer"
          />
        </div>
      )}
      {/* Reminder button */}
      <div className="mt-4 flex items-center space-x-2">
        <div className="w-full">
          <label htmlFor="reminder_unit" className="block text-sm font-medium mb-1">
            Reminder
          </label>
          <Select
            name="reminder_unit"
            value={form.reminder_unit || 'none'}
            onValueChange={
              (value) => setForm({
                ...form,
                reminder_unit: value as AppointmentItem["reminder_unit"]
              })
            }
          >
            <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
              <SelectValue placeholder="Pilih Reminder" />
            </SelectTrigger>
            <SelectContent className="capitalize">
              {getReminderOptions(includeTime).map((option) => (
                <SelectItem key={option} value={option}>
                  {option}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>

      {/* Duration */}
      <div>
        <label htmlFor="duration" className="block text-sm font-medium mb-1">
          Duration (minutes)
        </label>
        <Input
          id="duration"
          name="duration"
          type="text"
          min="0"
          step="10"
          value={form.duration ? form.duration.toLocaleString('id-ID') : ''}
          onChange={
            (e) => setForm({
              ...form,
              duration: handleNumericFormatChange(e.target.value)
            })
          }
          placeholder="Masukkan durasi appointment"
        />
      </div>
      {/* Status */}
      <div>
        <label htmlFor="status" className="block text-sm font-medium mb-1">
          Status <span className="text-red-500">*</span>
        </label>
        <Select
          name="status"
          value={form.status}
          onValueChange={
            (value) => setForm({
              ...form,
              status: value as AppointmentItem["status"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {appointmentStatus.map((status) => (
              <SelectItem key={status} value={status}>
                {status}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Location */}
      <div>
        <label htmlFor="location" className="block text-sm font-medium mb-1">
          Location
        </label>
        <Input
          id="location"
          name="location"
          type="text"
          value={form.location}
          onChange={
            (e) => setForm({
              ...form,
              location: e.target.value
            })
          }
          placeholder="Masukkan lokasi appointment Anda"
        />
      </div>
      {/* Action buttons */}
      <div className="gap-3 flex flex-col sm:flex-row justify-start pt-2">
        <Button
          variant="outline"
          type="button"
          onClick={close}
          className="hover:text-accent"
        >
          Cancel
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}