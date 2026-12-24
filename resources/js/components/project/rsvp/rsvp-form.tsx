import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { useForm } from "@inertiajs/react";
import { guestRoute } from "@/lib/guest-route";
import type { RsvpManagementRow } from "@/types/project/rsvp";

type RsvpFormProps = {
  close: () => void;
  rsvp: RsvpManagementRow;
  overrideTemplate: string;
  planningCycleVersion: string;
}

export default function RsvpForm({
  close,
  rsvp,
  overrideTemplate,
  planningCycleVersion,
}: RsvpFormProps) {
  const form = useForm({
    attendance_status: rsvp.attendance_status === 'tidak_hadir' ? 'tidak_hadir' : 'hadir',
    pax_confirmed: rsvp.pax_confirmed ?? 1,
    expected_cycle: planningCycleVersion,
  });

  return (
    <form
      className="p-4 space-y-4"
      onSubmit={(e) => {
        e.preventDefault();
        form.patch(guestRoute(overrideTemplate, rsvp.guest_id), {
          onSuccess: () => close(),
        });
      }}
    >
      {/* Guest */}
      <div>
        <label className="block text-sm font-medium mb-1">Guest</label>
        <Input type="text" value={rsvp.guest_name} disabled readOnly aria-label="Nama Guest" />
      </div>
      {/* Attendance Status */}
      <div>
        <label htmlFor="attendance_status" className="block text-sm font-medium mb-1">
          Status Kehadiran <span className="text-red-500" aria-hidden="true">*</span>
        </label>
        <Select
          name="attendance_status"
          value={form.data.attendance_status}
          onValueChange={(value) => {
            form.setData('attendance_status', value);
            form.setData('pax_confirmed', value === 'tidak_hadir' ? 0 : Math.max(1, form.data.pax_confirmed));
          }}
          required
        >
          <SelectTrigger id="attendance_status" className="w-full hover:border-accent cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="hadir" className="cursor-pointer">Hadir</SelectItem>
            <SelectItem value="tidak_hadir" className="cursor-pointer">Tidak Hadir</SelectItem>
          </SelectContent>
        </Select>
      </div>
      {/* Pax Confirmed */}
      <div>
        <label htmlFor="pax_confirmed" className="block text-sm font-medium mb-1">
          Jumlah Pax <span className="text-red-500" aria-hidden="true">*</span>
        </label>
        <Input
          id="pax_confirmed"
          name="pax_confirmed"
          type="number"
          min={form.data.attendance_status === 'hadir' ? 1 : 0}
          max={5}
          value={form.data.pax_confirmed}
          disabled={form.data.attendance_status === 'tidak_hadir'}
          onChange={(e) => form.setData('pax_confirmed', Math.max(0, Math.min(5, Number(e.target.value) || 0)))}
          required
        />
        <p className="text-xs text-muted-foreground mt-1">
          {form.data.attendance_status === 'tidak_hadir' ? 'Tidak Hadir selalu berjumlah 0 pax.' : 'Maksimal 5 pax.'}
        </p>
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
          {form.processing ? 'Menyimpan…' : 'Simpan Override'}
        </Button>
      </div>
    </form>
  );
}
