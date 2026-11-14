import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { useForm } from "@inertiajs/react";
import { guestRoute } from "@/lib/guest-route";
import { postJson } from "@/lib/json-request";
import type { GuestManagementRow } from "@/types/project/guest";

type RemoveGuestFormProps = {
  close: () => void;
  guest: GuestManagementRow;
  previewTemplate: string;
  removeTemplate: string;
  planningCycleVersion: string;
  removalReasons: Record<string, { label: string; message: string }>;
};

export default function RemoveGuestForm({
  close,
  guest,
  previewTemplate,
  removeTemplate,
  planningCycleVersion,
  removalReasons,
}: RemoveGuestFormProps) {
  const form = useForm({
    reason_code: "",
    expected_cycle: planningCycleVersion,
  });
  const [preview, setPreview] = useState<{ label: string; message: string } | null>(null);
  const [previewing, setPreviewing] = useState(false);
  const [previewError, setPreviewError] = useState<string | null>(null);

  const loadPreview = async (): Promise<void> => {
    setPreviewing(true);
    setPreviewError(null);
    setPreview(null);
    try {
      const response = await postJson(guestRoute(previewTemplate, guest.id), {
        reason_code: form.data.reason_code,
        expected_cycle: planningCycleVersion,
      });
      if (!response.ok) {
        setPreviewError(response.status === 409
          ? 'Wedding atau siklus berubah. Muat ulang halaman sebelum melanjutkan.'
          : 'Pratinjau tidak tersedia. Coba lagi.');
        return;
      }
      const contentType = response.headers.get('Content-Type') ?? '';
      if (!contentType.includes('application/json')) {
        setPreviewError('Sesi berubah. Muat ulang halaman untuk melanjutkan.');
        return;
      }
      const data = await response.json() as { label?: unknown; message?: unknown };
      if (typeof data.label !== 'string' || typeof data.message !== 'string') {
        setPreviewError('Respons pratinjau tidak valid.');
        return;
      }
      setPreview({ label: data.label, message: data.message });
    } catch {
      setPreviewError('Pratinjau tidak dapat dimuat. Periksa koneksi Anda.');
    } finally {
      setPreviewing(false);
    }
  };

  return (
    <form
      className="p-4 space-y-4"
      onSubmit={(e) => {
        e.preventDefault();
        if (!preview) {
          void loadPreview();
          return;
        }
        form.post(guestRoute(removeTemplate, guest.id), {
          onSuccess: () => close(),
        });
      }}
    >
      <p className="text-sm text-muted-foreground">
        Guest: <span className="font-semibold text-foreground">{guest.name}</span>
      </p>
      {/* Reason */}
      <div>
        <label htmlFor="reason_code" className="block text-sm font-medium mb-1">
          Alasan <span className="text-red-500" aria-hidden="true">*</span>
        </label>
        <Select
          name="reason_code"
          value={form.data.reason_code}
          onValueChange={(value) => {
            form.setData('reason_code', value);
            setPreview(null);
            setPreviewError(null);
          }}
          required
        >
          <SelectTrigger id="reason_code" className="w-full cursor-pointer">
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

      {/* Preview */}
      {preview && (
        <div role="status" className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
          <p className="font-semibold">{preview.label}</p>
          <p>{preview.message}</p>
        </div>
      )}
      {previewError && (
        <p role="alert" className="text-sm text-red-600">{previewError}</p>
      )}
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
          variant={preview ? 'destructive' : 'default'}
          disabled={form.processing || previewing || form.data.reason_code === ''}
        >
          {preview
            ? (form.processing ? 'Menghapus…' : 'Hapus Guest')
            : (previewing ? 'Memuat pratinjau…' : 'Lihat pesan')}
        </Button>
      </div>
    </form>
  );
}
