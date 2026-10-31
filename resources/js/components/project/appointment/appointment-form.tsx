import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { AppointmentItem, appointmentRecurrenceUnit, appointmentRecurrenceUnitEnum, appointmentStatus, ReccurenceGroup } from "@/types/project/appointment";

type AppointmentFormProps = {
  close: () => void;
  appointment?: AppointmentItem;
};

export default function AppointmentForm({
  close,
  appointment
}: AppointmentFormProps) {
  // Format Date to HH:MM
  const formatTimeToHHMM = (date: Date): string => {
    const hours = date.getHours().toString().padStart(2, '0');
    const minutes = date.getMinutes().toString().padStart(2, '0');
    return `${hours}:${minutes}`;
  };
  // Include Time Toggle State
  const [includeTime, setIncludeTime] = useState<boolean>(false);
  // Include Recurrence Toggle State
  const [includeRecurrence, setIncludeRecurrence] = useState<boolean>(false);
  // Form State
  const [form, setForm] = useState<
    Omit<
      AppointmentItem,
      "appointment_id" | "created_at" | "updated_at"
    >
  >({
    title: "",
    description: "",
    start_at: new Date(),
    start_time: formatTimeToHHMM(new Date()),
    duration: 0,
    location: "",
    status: "planned",
    reminder_preset: "none",
    reccurence_group: {
      reccurence_interval: 1,
      reccurence_unit: "day",
      reccurence_count: 1
    }
  });

  // Set Form State based on Appointment Data
  useEffect(() => {
    if (appointment) {
      setForm({
        title: appointment.title ?? "",
        description: appointment.description ?? "",
        start_at: appointment.start_at ?? new Date(),
        start_time: appointment.start_time ?? formatTimeToHHMM(appointment.start_at ?? new Date()),
        duration: appointment.duration ?? 0,
        location: appointment.location ?? "",
        status: appointment.status ?? "planned",
        reminder_preset: appointment.reminder_preset ?? "none",
        reccurence_group: appointment.reccurence_group
      });

      // Set Include Recurrence based on Appointment Data
      if (appointment.reccurence_group && appointment.reccurence_group.reccurence_interval > 0) {
        setIncludeRecurrence(true);
      }
    }
  }, [appointment]);

  /**
   * Handle numeric format change
   */
  const handleNumericFormatChange = (value: string) => {
    const raw = value.replace(/\./g, '');
    return raw ? Number(raw) : 0;
  };

  /**
   * Get reminder options
   */
  const getReminderOptions = (isTimeIncluded: boolean) => {
    return [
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
  };

  /**
   * Recurrence units with Indonesian labels
   */
  const recurrenceUnits = [
    { value: "day", label: "Hari" },
    { value: "week", label: "Minggu" },
    { value: "month", label: "Bulan" },
    { value: "year", label: "Tahun" }
  ];

  /**
   * Get recurrence summary
   */
  const getRecurrenceSummary = () => {
    const interval = form.reccurence_group.reccurence_interval || 1;
    const count = form.reccurence_group.reccurence_count || 1;
    const unitLabel = recurrenceUnits.find(u => u.value === form.reccurence_group.reccurence_unit)?.label.toLowerCase() || "minggu";

    return `Acara diulangi setiap ${interval} ${unitLabel} sekali, sebanyak ${count} kali pengulangan.`;
  };

  return (
    <Form className="p-4 h-[calc(100vh-200px)] space-y-4 overflow-y-auto" onSubmit={(e) => e.preventDefault()}>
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
          onChange={(e) => setForm({ ...form, title: e.target.value })}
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
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          placeholder="Masukkan deskripsi"
        />
      </div>

      {/* Start Date & Include Time Toggle */}
      <div>
        {/* Start Date */}
        <label htmlFor="start_at" className="block text-sm font-medium mb-1">
          Start Date <span className="text-red-500">*</span>
        </label>
        <Input
          id="start_at"
          name="start_at"
          type="date"
          value={form.start_at.toISOString().split('T')[0]}
          onChange={(e) => setForm({ ...form, start_at: new Date(e.target.value) })}
          className="cursor-pointer"
        />
        <div className="my-2 gap-5 flex flex-wrap items-center">
          {/* Include Time Toggle */}
          <div className="gap-2 flex items-center">
            <Input
              type="checkbox"
              id="include_time"
              checked={includeTime}
              onChange={(e) => setIncludeTime(e.target.checked)}
              className="size-3.5 rounded border-gray-300 text-primary focus:ring-primary cursor-pointer"
            />
            <label htmlFor="include_time" className="gap-1.5 flex items-center text-sm font-medium cursor-pointer">
              {/* <Clock className="size-4" /> */}
              Include Time
            </label>
          </div>
          {/* Recurrence Toggle */}
          <div className="gap-2 flex items-center">
            <div className="gap-2 flex items-center">
              <Input
                type="checkbox"
                id="include_recurrence"
                checked={includeRecurrence}
                onChange={(e) => setIncludeRecurrence(e.target.checked)}
                className="size-3.5 rounded border-gray-300 text-primary focus:ring-primary cursor-pointer"
              />
              <label htmlFor="include_recurrence" className="gap-1.5 flex items-center text-sm font-medium cursor-pointer">
                {/* <Repeat className="size-4" /> */}
                Repeat Appointment
              </label>
            </div>
          </div>
        </div>
      </div>
      {/* Start Time */}
      {includeTime && (
        <div className="mt-2">
          <label htmlFor="start_time" className="block text-sm font-medium mb-1">
            Start Time
          </label>
          <Input
            id="start_time"
            name="start_time"
            type="time"
            value={form.start_time}
            onChange={(e) => setForm({ ...form, start_time: e.target.value })}
            className="cursor-pointer"
          />
        </div>
      )}
      {/* Recurrence Section */}
      <div>
        {/* Recurrence Inputs Section */}
        {includeRecurrence && (
          <div className="mt-3 p-3.5 gap-3 rounded-lg border bg-muted transition-all">
            <div className="gap-3 flex flex-wrap items-center">
              <div className="gap-3 grid grid-cols-1 sm:grid-cols-2">
                {/* Recurrence Interval */}
                <div>
                  <label className="mb-1 block text-xs font-medium text-muted-foreground">
                    Ulangi Setiap
                  </label>
                  <Input
                    type="number"
                    min="1"
                    value={form.reccurence_group.reccurence_interval}
                    onChange={(e) => setForm({
                      ...form,
                      reccurence_group: {
                        ...form.reccurence_group,
                        reccurence_interval: Math.max(1, parseInt(e.target.value) || 1)
                      }
                    })}
                    placeholder="1"
                  />
                </div>
                {/* Recurrence Unit */}
                <div className="">
                  <label className="mb-1 block text-xs font-medium text-muted-foreground">
                    Satuan Waktu
                  </label>
                  <Select
                    value={form.reccurence_group.reccurence_unit}
                    onValueChange={(value) => setForm({
                      ...form,
                      reccurence_group: {
                        ...form.reccurence_group,
                        reccurence_unit: value as ReccurenceGroup["reccurence_unit"]
                      }
                    })}
                  >
                    <SelectTrigger className="w-full max-h-12 h-12 bg-white capitalize cursor-pointer">
                      <SelectValue placeholder="Pilih Waktu" />
                    </SelectTrigger>
                    <SelectContent>
                      {appointmentRecurrenceUnit.map((unit) => (
                        <SelectItem key={unit} value={unit} className="capitalize">
                          {unit}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>
              </div>
              {/* Recurrence Count */}
              <div className="w-full">
                <label className="mb-1 block text-xs font-medium text-muted-foreground">
                  Jumlah Pengulangan
                </label>
                <Input
                  type="number"
                  min="1"
                  value={form.reccurence_group.reccurence_count}
                  onChange={(e) => setForm({
                    ...form,
                    reccurence_group: {
                      ...form.reccurence_group,
                      reccurence_count: Math.max(1, parseInt(e.target.value) || 1)
                    }
                  })}
                  placeholder="1"
                />
              </div>
            </div>
            {/* Reccurence Preview */}
            <div className="p-2.5 gap-2 flex items-center text-xs text-muted-foreground bg-background/80 rounded border border-dashed">
              <span className="w-2 h-2 rounded-full bg-primary inline-block shrink-0" />
              <span>{getRecurrenceSummary()}</span>
            </div>
          </div>
        )}
      </div>
      {/* Reminder preset */}
      <div>
        <label htmlFor="reminder_preset" className="block text-sm font-medium mb-1">
          Reminder
        </label>
        <Select
          name="reminder_preset"
          value={form.reminder_preset || 'none'}
          onValueChange={(value) => setForm({
            ...form,
            reminder_preset: value as AppointmentItem["reminder_preset"]
          })}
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
      {/* Duration */}
      <div>
        <label htmlFor="duration" className="block text-sm font-medium mb-1">
          Duration (minutes)
        </label>
        <Input
          id="duration"
          name="duration"
          type="text"
          value={form.duration ? form.duration.toLocaleString('id-ID') : ''}
          onChange={(e) => setForm({
            ...form,
            duration: handleNumericFormatChange(e.target.value)
          })}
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
          onValueChange={(value) => setForm({
            ...form,
            status: value as AppointmentItem["status"]
          })}
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {appointmentStatus.filter((s) => s !== "finished").map((status) => (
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
          onChange={(e) => setForm({ ...form, location: e.target.value })}
          placeholder="Masukkan lokasi appointment Anda"
        />
      </div>
      {/* Action buttons */}
      <div className="gap-3 flex flex-col sm:flex-row justify-start pt-2">
        <Button variant="outline" type="button" onClick={close} className="hover:text-accent">
          Cancel
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}