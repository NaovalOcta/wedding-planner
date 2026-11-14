import { Button } from "@/components/ui/button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { useForm } from "@inertiajs/react";
import type { GuestManagementRow } from "@/types/project/guest";

type BulkRemoveFormProps = {
  close: () => void;
  guests: GuestManagementRow[];
  bulkRemoveTemplate: string;
  planningCycleVersion: string;
  removalReasons: Record<string, { label: string; message: string }>;
  onComplete: () => void;
};

export default function BulkRemoveForm({
  close,
  guests,
  bulkRemoveTemplate,
  planningCycleVersion,
  removalReasons,
  onComplete,
}: BulkRemoveFormProps) {
  const moderationVersions = Object.fromEntries(
    guests.map((guest) => [guest.id, guest.moderation_version ?? 0]),
  );
  const form = useForm({
    guest_ids: guests.map((guest) => guest.id),
    moderation_versions: moderationVersions,
    reason_code: "",
    expected_cycle: planningCycleVersion,
  });

  return (
    <form
      className="p-4 space-y-4"
      onSubmit={(e) => {
        e.preventDefault();
        form.post(bulkRemoveTemplate, {
          onSuccess: () => {
            onComplete();
            close();
          },
        });
      }}
    >
      {guests.length > 50 && (
        <p role="alert" className="text-sm text-red-600">
          Maksimal 50 tamu per aksi penghapusan. Kurangi pilihan sebelum melanjutkan.
        </p>
      )}
      <p className="text-sm text-muted-foreground">
        Menghapus <span className="font-semibold text-foreground">{guests.length} Guest</span> terpilih. Tindakan ini memindahkan tamu keluar dari daftar aktif.
      </p>
      {/* Reason */}
      <div>
        <label htmlFor="bulk_reason_code" className="block text-sm font-medium mb-1">
          Alasan <span className="text-red-500" aria-hidden="true">*</span>
        </label>
        <Select
          name="reason_code"
          value={form.data.reason_code}
          onValueChange={(value) => form.setData('reason_code', value)}
          required
        >
          <SelectTrigger id="bulk_reason_code" className="w-full cursor-pointer">
            <SelectValue placeholder="Pilih alasan" />
          </SelectTrigger>
          <SelectContent>
            {Object.entries(removalReasons).map(([code, item]) => (
              <SelectItem key={code} value={code} className="cursor-pointer">
                {item.label}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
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
        <Button
          type="submit"
          variant="destructive"
          disabled={form.processing || form.data.reason_code === '' || guests.length > 50}
        >
          {form.processing ? 'Menghapus…' : `Hapus ${guests.length} Guest`}
        </Button>
      </div>
    </form>
  );
}
