import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Form } from "@inertiajs/react";
import { EventRundownItem } from "@/types/project/event_rundown";
import { TextArea } from "@/components/ui/input-text-area";

type EventRundownFormProps = {
  close: () => void;
  eventRundown?: EventRundownItem
}

export default function EventRundownForm({
  close,
  eventRundown
}: EventRundownFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      EventRundownItem,
      "id" | "event_id" | "created_at" | "updated_at"
    >
  >({
    activity_name: "",
    description: "",
    start_at: new Date(),
    end_at: new Date()
  });

  /**
   * If rundown Exist -> Fill the data
   * If rundown Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      activity_name: eventRundown?.activity_name ?? "",
      description: eventRundown?.description ?? "",
      start_at: eventRundown?.start_at ?? new Date(),
      end_at: eventRundown?.end_at ?? new Date(),
    });
  }, [eventRundown]);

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
    <Form className="p-4 space-y-4" onSubmit={(e) => e.preventDefault()}>
      {/* Activity Name */}
      <div>
        <label htmlFor="activity_name" className="block text-sm font-medium mb-1">
          Activity Name <span className="text-red-500">*</span>
        </label>
        <Input
          id="activity_name"
          name="activity_name"
          value={form.activity_name}
          onChange={
            (e) => setForm({
              ...form,
              activity_name: e.target.value
            })
          }
          placeholder="Masukkan judul aktivitas"
        />
      </div>
      <div>
        <label htmlFor="description" className="block text-sm font-medium mb-1">
          Description <span className="text-red-500">*</span>
        </label>
        <TextArea
          id="description"
          name="description"
          value={form.description}
          maxLength={500}
          onChange={({ target }) => setForm({ ...form, description: target.value })}
          placeholder="Masukkan deskripsi aktivitas"
        />
      </div>
      {/* Start date */}
      <div>
        <label htmlFor="start_at" className="block text-sm font-medium mb-1">
          Start date <span className="text-red-500">*</span>
        </label>
        <Input
          id="start_at"
          name="start_at"
          type="datetime-local"
          value={formatToDatetimeLocal(form.start_at)}
          onChange={(e) =>
            setForm({
              ...form,
              start_at: new Date(e.target.value),
            })
          }
          className="cursor-pointer"
        />
      </div>
      {/* End date */}
      <div>
        <label htmlFor="end_at" className="block text-sm font-medium mb-1">
          End date <span className="text-red-500">*</span>
        </label>
        <Input
          id="end_at"
          name="end_at"
          type="datetime-local"
          value={formatToDatetimeLocal(form.end_at)}
          onChange={(e) =>
            setForm({
              ...form,
              end_at: new Date(e.target.value),
            })
          }
          className="cursor-pointer"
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