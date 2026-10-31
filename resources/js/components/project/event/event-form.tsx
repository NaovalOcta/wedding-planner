import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { EventItem } from "@/types/project/event";
import { appointmentStatus } from "@/types/project/appointment";

type EventFormProps = {
  close: () => void;
  event?: EventItem
}

export default function EventForm({
  close,
  event
}: EventFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      EventItem,
      "event_id" | "created_at" | "updated_at"
    >
  >({
    title: "",
    description: "",
    start_at: new Date(),
    end_at: new Date(),
    location: "",
    status: "planned",
    cancellation_reason: "",
  });

  /**
   * If appointment Exist -> Fill the data
   * If appointment Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      title: event?.title ?? "",
      description: event?.description ?? "",
      start_at: event?.start_at ?? new Date(),
      end_at: event?.end_at ?? new Date(),
      location: event?.location ?? "",
      status: event?.status ?? "planned",
      cancellation_reason: event?.cancellation_reason ?? "",
    });
  }, [event]);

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
          required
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
          type="datetime-local"
          value={formatToDatetimeLocal(form.start_at)}
          onChange={(e) => setForm({
            ...form,
            start_at: new Date(e.target.value)
          })}
          placeholder="Masukkan tanggal mulai"
          className="cursor-pointer"
          required
        />
      </div>
      {/* End Date */}
      <div>
        <label htmlFor="end_at" className="block text-sm font-medium mb-1">
          End Date <span className="text-red-500">*</span>
        </label>
        <Input
          id="end_at"
          name="end_at"
          type="datetime-local"
          min={formatToDatetimeLocal(form.start_at)}
          value={formatToDatetimeLocal(form.end_at)}
          onChange={(e) => setForm({
            ...form,
            end_at: new Date(e.target.value)
          })}
          placeholder="Masukkan tanggal selesai"
          className="cursor-pointer"
          required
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
              status: value as EventItem["status"]
            })
          }
          required
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {appointmentStatus.filter((status) => status !== "finished").map((status) => (
              <SelectItem key={status} value={status}>
                {status}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Cancellation Reason */}
      {form.status === "canceled" &&
        (
          <div>
            <label htmlFor="cancellation_reason" className="block text-sm font-medium mb-1">
              Cancellation Reason
            </label>
            <Input
              id="cancellation_reason"
              name="cancellation_reason"
              type="text"
              value={form.cancellation_reason}
              onChange={
                (e) => setForm({
                  ...form,
                  cancellation_reason: e.target.value
                })
              }
              placeholder="Masukkan alasan pembatalan event"
            />
          </div>
        )
      }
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