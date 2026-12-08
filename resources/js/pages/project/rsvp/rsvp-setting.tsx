import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Head, useForm } from "@inertiajs/react";
import { Clock } from "lucide-react";
import { useState } from "react";
import { postJson } from "@/lib/json-request";

export type RsvpSettingPageProps = {
  weddingId: string;
  planningCycleVersion: string;
  settings: {
    max_pax_per_rsvp: number;
    /** 0 means unlimited capacity. */
    capacity: number;
    rsvp_deadline_days_before: number;
  };
  invitation: {
    state: string;
    generation: number;
    expires_at: string | null;
    can_generate: boolean;
    can_copy: boolean;
    can_regenerate: boolean;
  } | null;
  invitationTemplates: {
    generate: string;
    copy: string;
    regenerate: string;
  };
  updateSettingsTemplate: string;
  permissions: {
    manage: boolean;
    capabilities: {
      view: boolean;
      updateSettings: boolean;
      copyLink: boolean;
      regenerateLink: boolean;
    };
  };
};

function formatExpiration(iso: string | null): string {
  if (!iso) {
    return 'belum tersedia';
  }
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return 'belum tersedia';
  }

  return date.toLocaleDateString('id-ID', {
    weekday: 'long',
    year: 'numeric',
    month: 'long',
    day: 'numeric',
    timeZone: 'Asia/Jakarta',
  });
}

export default function RsvpSetting({
  planningCycleVersion,
  settings,
  invitation: initialInvitation,
  invitationTemplates,
  updateSettingsTemplate,
  permissions,
}: RsvpSettingPageProps) {
  const isOwner = permissions.manage;
  const canUpdate = permissions.capabilities.updateSettings;
  const [invitation, setInvitation] = useState(initialInvitation);
  const [isCopied, setIsCopied] = useState(false);
  const [linkPending, setLinkPending] = useState(false);
  const [linkMessage, setLinkMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);

  const form = useForm({
    max_pax_per_rsvp: settings.max_pax_per_rsvp,
    capacity: settings.capacity,
    rsvp_deadline_days_before: settings.rsvp_deadline_days_before,
    expected_cycle: planningCycleVersion,
  });
  const [unlimitedCapacity, setUnlimitedCapacity] = useState(settings.capacity === 0);
  const [capacityDraft, setCapacityDraft] = useState(settings.capacity > 0 ? String(settings.capacity) : '');
  const [capacityError, setCapacityError] = useState('');

  const handleCancel = () => {
    form.setData({
      max_pax_per_rsvp: settings.max_pax_per_rsvp,
      capacity: settings.capacity,
      rsvp_deadline_days_before: settings.rsvp_deadline_days_before,
      expected_cycle: planningCycleVersion,
    });
    setUnlimitedCapacity(settings.capacity === 0);
    setCapacityDraft(settings.capacity > 0 ? String(settings.capacity) : '');
    setCapacityError('');
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!canUpdate || form.processing) {
      return;
    }
    const capacity = unlimitedCapacity ? 0 : Number(capacityDraft);
    if (!unlimitedCapacity && (!Number.isInteger(capacity) || capacity < 1 || capacity > 2147483647)) {
      setCapacityError('Masukkan kapasitas yang valid, minimal 1.');
      return;
    }
    setCapacityError('');
    form.transform((data) => ({ ...data, capacity }));
    form.patch(updateSettingsTemplate);
  };

  const handleGenerateLink = (): void => {
    if (!invitation || linkPending) {
      return;
    }
    setLinkPending(true);
    setLinkMessage(null);
    void postJson(invitationTemplates.generate, { expected_generation: invitation.generation })
      .then(async (response) => {
        if (response.status === 409) {
          setLinkMessage({ tone: 'error', text: 'Link berubah. Muat ulang halaman untuk melanjutkan.' });
          return;
        }
        if (!response.ok) {
          setLinkMessage({ tone: 'error', text: 'Link tidak dapat dibuat. Coba lagi.' });
          return;
        }
        const data = await response.json() as { generation?: number; expires_at?: string | null };
        setInvitation({
          state: 'active',
          generation: Number(data.generation ?? invitation.generation + 1),
          expires_at: typeof data.expires_at === 'string' ? data.expires_at : null,
          can_generate: false,
          can_copy: true,
          can_regenerate: true,
        });
        setLinkMessage({ tone: 'success', text: 'Link RSVP berhasil dibuat.' });
      })
      .catch(() => setLinkMessage({ tone: 'error', text: 'Permintaan gagal. Periksa koneksi Anda.' }))
      .finally(() => setLinkPending(false));
  };

  const handleCopy = () => {
    if (!invitation || linkPending) {
      return;
    }
    setLinkPending(true);
    setLinkMessage(null);
    void postJson(invitationTemplates.copy, { expected_generation: invitation.generation })
      .then(async (response) => {
        if (!response.ok) {
          setLinkMessage({
            tone: 'error',
            text: response.status === 409
              ? 'Link tidak tersedia atau berubah. Muat ulang halaman.'
              : 'Tautan tidak dapat disalin. Coba lagi.',
          });
          return;
        }
        const data = await response.json() as { url?: string };
        if (typeof data.url !== 'string' || data.url === '') {
          setLinkMessage({ tone: 'error', text: 'Respons salinan tidak valid.' });
          return;
        }
        try {
          await navigator.clipboard.writeText(data.url);
        } catch {
          setLinkMessage({ tone: 'error', text: 'Clipboard ditolak oleh browser. Salin manual tidak tersedia.' });
          return;
        }
        setIsCopied(true);
        setLinkMessage({ tone: 'success', text: 'Link berhasil disalin ke clipboard.' });
        window.setTimeout(() => setIsCopied(false), 2000);
      })
      .catch(() => setLinkMessage({ tone: 'error', text: 'Permintaan gagal. Periksa koneksi Anda.' }))
      .finally(() => setLinkPending(false));
  };

  const handleRegenerateLink = (): void => {
    if (!invitation || linkPending) {
      return;
    }
    if (!window.confirm('Buat link baru? Link lama tidak akan bisa dipakai lagi.')) {
      return;
    }
    setLinkPending(true);
    setLinkMessage(null);
    const operation = invitation.generation === 0 ? invitationTemplates.generate : invitationTemplates.regenerate;
    void postJson(operation, { expected_generation: invitation.generation })
      .then(async (response) => {
        if (response.status === 409) {
          setLinkMessage({ tone: 'error', text: 'Link berubah. Muat ulang halaman untuk melanjutkan.' });
          return;
        }
        if (!response.ok) {
          setLinkMessage({ tone: 'error', text: 'Link tidak dapat dibuat ulang. Coba lagi.' });
          return;
        }
        const data = await response.json() as { generation?: number; expires_at?: string | null };
        setInvitation({
          state: 'active',
          generation: Number(data.generation ?? invitation.generation + 1),
          expires_at: typeof data.expires_at === 'string' ? data.expires_at : null,
          can_generate: false,
          can_copy: true,
          can_regenerate: true,
        });
        setLinkMessage({ tone: 'success', text: 'Link baru berhasil dibuat. Link lama tidak berlaku lagi.' });
      })
      .catch(() => setLinkMessage({ tone: 'error', text: 'Permintaan gagal. Periksa koneksi Anda.' }))
      .finally(() => setLinkPending(false));
  };

  const linkStateBadge = invitation?.state === 'active'
    ? { label: 'Link Aktif', className: 'bg-emerald-100 text-emerald-800 border-emerald-200' }
    : invitation?.state === 'not_generated'
      ? { label: 'Belum Dibuat', className: 'bg-amber-100 text-amber-800 border-amber-200' }
      : { label: 'Tidak Tersedia', className: 'bg-slate-100 text-slate-700 border-slate-200' };
  const canCopy = Boolean(invitation?.can_copy) && !linkPending;
  const canRegenerate = Boolean(invitation && (invitation.can_regenerate || invitation.can_generate)) && !linkPending;

  return (
    <>
      <Head title="Manage RSVP Settings" />
      <div className="w-full space-y-6 break-all sm:break-normal">
        {/* Header Section */}
        <div className="mt-10 mx-10 text-center">
          <h1 className="text-3xl text-foreground font-semibold">RSVP Settings</h1>
          <p className="text-muted-foreground">
            Kelola pengaturan RSVP Anda disini.
          </p>
        </div>

        <div className="max-w-3xl w-full mx-auto p-10 space-y-5 rounded-lg border border-border bg-white">
          {/* RSVP Link Section */}
          <div className="w-full p-5 gap-6 flex flex-wrap justify-between items-center bg-card border rounded-lg shadow-sm">
            {/* RSVP Link Header Section */}
            <div className="w-full flex flex-wrap justify-between items-start sm:items-center gap-2">
              <div>
                <h2 className="text-base font-semibold text-foreground">RSVP Link</h2>
                <p className="text-xs text-muted-foreground">
                  Masa berlaku tautan disesuaikan dengan tenggat waktu yang Anda atur.
                </p>
              </div>
              {isOwner && (
                <span className={`px-2.5 py-0.5 inline-flex items-center rounded-full text-xs font-medium border ${linkStateBadge.className}`}>
                  {linkStateBadge.label}
                </span>
              )}
            </div>
            {isOwner ? (
              <div className="w-full space-y-2 flex flex-col items-start">
                {/* Link Value (hidden; authorized copy returns it on demand) */}
                <Input
                  readOnly
                  className="w-full bg-muted/50 text-sm font-mono"
                  value="Tautan undangan dikirim lewat tombol Copy"
                  aria-label="Tautan RSVP tersembunyi"
                />
                <div className="w-auto gap-2 flex flex-wrap items-start">
                  {/* Generate (first cycle recovery) */}
                  {invitation?.can_generate && (
                    <Button
                      type="button"
                      onClick={handleGenerateLink}
                      disabled={linkPending}
                    >
                      <div className="flex flex-wrap justify-start items-center">
                        <i className="fa-solid fa-wand-magic-sparkles mr-2" aria-hidden="true"></i>
                        <p>{linkPending ? 'Memproses…' : 'Generate Link'}</p>
                      </div>
                    </Button>
                  )}
                  {/* Copy Link */}
                  <Button
                    type="button"
                    onClick={handleCopy}
                    disabled={!canCopy}
                    asChild={false}
                  >
                    <div className="flex flex-wrap justify-start items-center">
                      <i className={`fa-solid ${isCopied ? "fa-check" : "fa-copy"} mr-2`} aria-hidden="true"></i>
                      <p>{isCopied ? "Link Copied!" : "Copy Link"}</p>
                    </div>
                  </Button>
                  {/* Regenerate Link */}
                  <Button
                    variant="outline"
                    onClick={handleRegenerateLink}
                    disabled={!canRegenerate}
                  >
                    <div className="flex flex-wrap justify-start items-center">
                      <i className="fa-solid fa-refresh mr-2" aria-hidden="true"></i>
                      <p>Regenerate Link</p>
                    </div>
                  </Button>
                </div>
                {linkMessage && (
                  <p role={linkMessage.tone === 'error' ? 'alert' : 'status'} className={`text-xs ${linkMessage.tone === 'error' ? 'text-red-600' : 'text-emerald-700'}`}>
                    {linkMessage.text}
                  </p>
                )}
              </div>
            ) : (
              <p className="w-full text-sm text-muted-foreground">
                Hanya pemilik Wedding yang dapat mengelola tautan undangan.
              </p>
            )}
            {/* RSVP Link Expiration Section */}
            <div className="flex items-center space-x-2 text-xs text-muted-foreground">
              <Clock className="w-4 h-4 text-amber-500" aria-hidden="true" />
              <span>
                Tautan ini akan expire pada:{" "}
                <strong className="text-foreground">
                  {formatExpiration(invitation?.expires_at ?? null)}
                </strong>
              </span>
            </div>
          </div>

          {/* Form Settings */}
          <form onSubmit={handleSave} className="space-y-5">
            <div className="gap-x-10 gap-y-4 grid grid-cols-1 sm:grid-cols-2">
              {/* Max Pax Per RSVP */}
              <div>
                <label htmlFor="max_pax_per_rsvp" className="mb-1 block text-sm font-medium">
                  Maximum Pax Per Invite
                </label>
                <Input
                  id="max_pax_per_rsvp"
                  name="max_pax_per_rsvp"
                  type="number"
                  min="1"
                  max="5"
                  value={form.data.max_pax_per_rsvp}
                  disabled={!canUpdate}
                  onChange={(e) => form.setData('max_pax_per_rsvp', Math.max(1, Math.min(5, Number(e.target.value) || 1)))}
                  placeholder="Contoh: 4"
                  required
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Maksimal pendamping yang bisa dibawa 1 tamu (maks. 5).
                </p>
              </div>
              {/* Capacity */}
              <fieldset className="space-y-2 sm:col-span-2">
                <legend className="text-sm font-medium">
                  Kapasitas Tamu
                </legend>
                <label className="flex min-h-10 items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    className="size-4 cursor-pointer accent-primary"
                    checked={!unlimitedCapacity}
                    aria-describedby="capacity-help"
                    disabled={!canUpdate || form.processing}
                    onChange={(e) => {
                      setUnlimitedCapacity(!e.target.checked);
                      setCapacityError('');
                      form.clearErrors('capacity');
                    }}
                  />
                  Batasi kapasitas total
                </label>
                {!unlimitedCapacity && (
                  <>
                    <label htmlFor="capacity" className="block text-sm font-medium">
                      Jumlah maksimum tamu
                    </label>
                    <Input
                      id="capacity"
                      name="capacity"
                      type="number"
                      min="1"
                      max="2147483647"
                      value={capacityDraft}
                      disabled={!canUpdate || form.processing}
                      required
                      aria-invalid={Boolean(capacityError || form.errors.capacity)}
                      aria-describedby={capacityError || form.errors.capacity ? 'capacity-help capacity-error' : 'capacity-help'}
                      onChange={(e) => {
                        setCapacityDraft(e.target.value);
                        setCapacityError('');
                        form.clearErrors('capacity');
                      }}
                    />
                  </>
                )}
                <p id="capacity-help" className="text-xs text-muted-foreground">
                  Aktifkan batas kapasitas untuk menentukan jumlah maksimum. Jika tidak diaktifkan, kapasitas tidak dibatasi.
                </p>
                {(capacityError || form.errors.capacity) && (
                  <p id="capacity-error" role="alert" className="text-sm text-destructive">
                    {capacityError || form.errors.capacity}
                  </p>
                )}
              </fieldset>
              {/* RSVP Deadline (Days Before) */}
              <div>
                <label htmlFor="rsvp_deadline_days_before" className="mb-1 block text-sm font-medium">
                  RSVP Deadline (Days Before Event)
                </label>
                <Input
                  id="rsvp_deadline_days_before"
                  name="rsvp_deadline_days_before"
                  type="number"
                  min="1"
                  max="365"
                  value={form.data.rsvp_deadline_days_before}
                  disabled={!canUpdate}
                  onChange={(e) => form.setData('rsvp_deadline_days_before', Math.max(1, Math.min(365, Number(e.target.value) || 1)))}
                  placeholder="Contoh: 7"
                  required
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Jumlah hari sebelum acara di mana form RSVP ditutup.
                </p>
              </div>
            </div>
            {/* Error Summary */}
            <p role="alert" className="text-sm text-red-600">
              {Object.entries(form.errors).filter(([field]) => field !== 'capacity').map(([, message]) => message).join(' ')}
            </p>
            {/* Action Buttons */}
            {canUpdate && (
              <div className="pt-4 gap-3 flex justify-start ">
                <Button
                  variant="outline"
                  type="button"
                  onClick={handleCancel}
                  disabled={form.processing}
                >
                  Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                  {form.processing ? 'Menyimpan…' : 'Save Setting'}
                </Button>
              </div>
            )}
          </form>
        </div>
      </div>
    </>
  );
}
