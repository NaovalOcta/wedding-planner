import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { RsvpItem, RsvpSettingItem } from "@/types/project/rsvp";
import { WeddingProjectItem } from "@/types/wedding-projects";
import { Head } from "@inertiajs/react";
import { Clock } from "lucide-react";
import { useState, useRef } from "react";

export default function RsvpSetting() {
  // Form state for managing RSVP Setting
  const [form, setForm] = useState<
    Pick<
      RsvpItem,
      "pax_confirmed"
    > &
    Pick<
      WeddingProjectItem,
      "rsvp_deadline_days_before" | "initial_guest_count"
    > &
    RsvpSettingItem
  >({
    pax_confirmed: 1,
    rsvp_deadline_days_before: 3,
    initial_guest_count: 100,
    max_pax_per_capacity: 4,
  });
  // State for copying RSVP URL
  const [isCopied, setIsCopied] = useState(false);
  // Ref for the form to revert changes
  const initialFormRef = useRef(form);

  /**
   * Handle Cancel
   * Revert form to initial state
   */
  const handleCancel = () => {
    setForm(initialFormRef.current);
  };

  /**
   * Handle Save
   * Submit form to server
   */
  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    // TODO: Implement handleSave logic
  };

  /**
   * Handle regenerate link
   */
  const handleRegenerateLink = (): void => {
    if (window.confirm(`Anda berhasil meregenerasi link!`)) {
      // TODO: Panggil fungsi regenerateLink
    }
  }

  /**
   * Get Expiration Date
   * Calculate expiration date based on rsvp_deadline_days_before
   */
  const getExpirationDate = (days: number) => {
    const targetDate = new Date();
    targetDate.setDate(targetDate.getDate() + (Number(days) || 0));
    return targetDate.toLocaleDateString("id-ID", {
      weekday: "long",
      year: "numeric",
      month: "long",
      day: "numeric",
    });
  };

  /**
   * RSVP Link URL
   * Construct RSVP link URL
   */
  const rsvpUrl = typeof window !== "undefined"
    ? `${window.location.origin}/rsvp/project-link`
    : "";

  /**
   * Handle Copy
   * Copy RSVP URL to clipboard
   * Set isCopied to true and reset after 2 seconds
   */
  const handleCopy = () => {
    navigator.clipboard.writeText(rsvpUrl);
    setIsCopied(true);
    setTimeout(() => setIsCopied(false), 2000);
  };

  return (
    <>
      <Head title="Manage RSVP Settings" />
      <div className="w-full p-6 space-y-6 break-all sm:break-normal">
        <div className="max-w-3xl w-full mx-auto p-10 space-y-5 rounded-lg border border-border bg-white">
          {/* Header Section */}
          <div className="text-start">
            <h1 className="text-3xl text-foreground font-semibold">RSVP Settings</h1>
            <p className="text-muted-foreground">
              Kelola pengaturan RSVP Anda disini.
            </p>
          </div>
          {/* RSVP Link Section */}
          <div className="w-full p-5 gap-6 flex flex-wrap justify-between items-center bg-card border rounded-lg shadow-sm truncate">
            {/* RSVP Link Header Section */}
            <div className="w-full flex flex-wrap justify-between items-start sm:items-center gap-2">
              <div>
                <h2 className="text-base font-semibold text-foreground">RSVP Link</h2>
                <p className="text-xs text-muted-foreground">
                  Masa berlaku tautan disesuaikan dengan tenggat waktu yang Anda atur.
                </p>
              </div>
              <span className="px-2.5 py-0.5 inline-flex items-center rounded-full text-xs font-medium bg-emerald-100 text-emerald-800 border border-emerald-200">
                Link Aktif
              </span>
            </div>
            {/* Copy Link & Regenerate Link Section */}
            <div className="w-full space-y-3 flex flex-col items-start">
              {/* Input RSVP URL */}
              <Input
                readOnly
                className="w-full bg-muted/50 text-sm font-mono"
                value={rsvpUrl}
              />
              <div className="w-full gap-2 flex flex-wrap items-start">
                {/* Copy Link */}
                <Button
                  type="button"
                  variant="default"
                  onClick={handleCopy}
                  asChild
                >
                  <div className="flex flex-wrap justify-start items-center">
                    <i className={`fa-solid ${isCopied ? "fa-check" : "fa-copy"} mr-2`}></i>
                    <p>{isCopied ? "Link Copied!" : "Copy Link"}</p>
                  </div>
                </Button>
                {/* Regenerate Link */}
                <Button
                  type="button"
                  variant="outline"
                  onClick={() => handleRegenerateLink()}
                  asChild
                >
                  <div className="flex flex-wrap justify-start items-center">
                    <i className="fa-solid fa-refresh mr-2"></i>
                    <p>Regenerate Link</p>
                  </div>
                </Button>
              </div>
            </div>
            {/* RSVP Link Expiration Section */}
            <div className="flex items-center space-x-2 text-xs text-muted-foreground">
              <Clock className="w-4 h-4 text-amber-500" />
              <span>
                Tautan ini akan expire pada:{" "}
                <strong className="text-foreground">
                  {getExpirationDate(form.rsvp_deadline_days_before ?? 1)}
                </strong>{" "}
                ({form.rsvp_deadline_days_before} hari dari sekarang)
              </span>
            </div>
          </div>

          {/* Form Settings */}
          <form onSubmit={handleSave} className="space-y-5">
            <div className="gap-x-10 gap-y-4 grid grid-cols-1 sm:grid-cols-2">
              {/* Initial Guest Count */}
              <div>
                <label htmlFor="initial_guest_count" className="mb-1 block text-sm font-medium">
                  Initial Guest Quota
                </label>
                <Input
                  id="initial_guest_count"
                  name="initial_guest_count"
                  type="number"
                  min="1"
                  value={form.initial_guest_count}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      initial_guest_count: Number(e.target.value)
                    })
                  }
                  placeholder="Contoh: 100"
                  required
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Perkiraan awal total tamu undangan.
                </p>
              </div>
              {/* Max Pax Per Capacity */}
              <div>
                <label htmlFor="max_pax_per_capacity" className="mb-1 block text-sm font-medium">
                  Maximum Pax Per Invite
                </label>
                <Input
                  id="max_pax_per_capacity"
                  name="max_pax_per_capacity"
                  type="number"
                  min="1"
                  value={form.max_pax_per_capacity}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      max_pax_per_capacity: Number(e.target.value)
                    })
                  }
                  placeholder="Contoh: 4"
                  required
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Maksimal pendamping yang bisa dibawa 1 tamu.
                </p>
              </div>
              {/* Default Pax Amount */}
              <div>
                <label htmlFor="pax_confirmed" className="mb-1 block text-sm font-medium">
                  Default Pax Amount
                </label>
                <Input
                  id="pax_confirmed"
                  name="pax_confirmed"
                  type="number"
                  min="1"
                  value={form.pax_confirmed}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      pax_confirmed: Number(e.target.value)
                    })
                  }
                  placeholder="Contoh: 1"
                  required
                />
                <p className="text-xs text-muted-foreground mt-1">
                  Jumlah pendamping awal saat tamu baru mengisi Guest Registration Form.
                </p>
              </div>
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
                  value={form.rsvp_deadline_days_before}
                  onChange={(e) =>
                    setForm({
                      ...form,
                      rsvp_deadline_days_before: Number(e.target.value)
                    })
                  }
                  placeholder="Contoh: 7"
                  required
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  Jumlah hari sebelum acara di mana form RSVP ditutup.
                </p>
              </div>
            </div>
            {/* Action Buttons */}
            <div className="pt-4 gap-3 flex flex-wrap justify-start">
              <Button
                variant="outline"
                type="button"
                onClick={handleCancel}
              >
                Cancel
              </Button>
              <Button type="submit">
                Save Setting
              </Button>
            </div>
          </form>
        </div>
      </div>
    </>
  );
}