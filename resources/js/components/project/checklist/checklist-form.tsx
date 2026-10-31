import { useState, useEffect, FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Form } from "@inertiajs/react";
import { ChecklistItem } from "@/types/project/checklist";

type ChecklistFormProps = {
  close: () => void;
  checklist?: ChecklistItem
}

export default function ChecklistForm({
  close,
  checklist
}: ChecklistFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      ChecklistItem,
      "checklist_id" | "tasks" | "createdAt" | "UpdatedAt"
    >
  >({
    title: "",
    description: "",
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      title: checklist?.title ?? "",
      description: checklist?.description ?? "",
    });
  }, [checklist]);

  return (
    <Form className="p-4 space-y-4" onSubmit={(e) => e.preventDefault()}>
      {/* Title */}
      <div>
        <label htmlFor="title" className="block text-sm font-medium mb-1">
          Title <span className="text-red-500">*</span>
        </label>
        <Input
          id="title"
          name="title"
          value={form.title}
          onChange={
            (e) => setForm({
              ...form,
              title: e.target.value
            })
          }
          placeholder="Masukkan judul Checlist"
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
          value={form.description ?? ""}
          onChange={(e) =>
            setForm({
              ...form,
              description: e.target.value || undefined
            })
          }
          placeholder="Masukkan Deskripsi singkat untuk Checklist"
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