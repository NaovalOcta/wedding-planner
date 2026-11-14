import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useForm } from "@inertiajs/react";
import { guestRoute } from "@/lib/guest-route";
import type { GuestManagementRow } from "@/types/project/guest";

type GuestFormProps = {
  close: () => void;
  guest: GuestManagementRow;
  nameTemplate: string;
  planningCycleVersion: string;
}

export default function GuestForm({
  close,
  guest,
  nameTemplate,
  planningCycleVersion,
}: GuestFormProps) {
  const form = useForm({
    name: guest.name,
    expected_cycle: planningCycleVersion,
  });

  return (
    <form
      className="p-4 space-y-4"
      onSubmit={(e) => {
        e.preventDefault();
        form.patch(guestRoute(nameTemplate, guest.id), {
          onSuccess: () => close(),
        });
      }}
    >
      {/* Name */}
      <div>
        <label htmlFor="name" className="block text-sm font-medium mb-1">
          Guest Name <span className="text-red-500" aria-hidden="true">*</span>
        </label>
        <Input
          id="name"
          name="name"
          type="text"
          value={form.data.name}
          maxLength={255}
          onChange={(e) => form.setData('name', e.target.value)}
          placeholder="Masukkan nama tamu"
          required
        />
      </div>
      <p role="alert" className="text-sm text-red-600">
        {Object.values(form.errors).join(' ')}
      </p>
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
        <Button type="submit" disabled={form.processing}>
          {form.processing ? 'Menyimpan…' : 'Simpan'}
        </Button>
      </div>
    </form>
  );
}
