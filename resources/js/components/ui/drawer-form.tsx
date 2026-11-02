import { useEffect, useRef } from "react";
import { Button } from "@/components/ui/button";
import { PanelLeftClose } from "lucide-react";
import { DrawerFormProps } from "@/types/project/ui/drawer-form";

export default function DrawerForm({
  isOpen,
  onClose,
  title,
  description,
  children,
  guarded = false,
}: DrawerFormProps) {
  const panel = useRef<HTMLElement>(null);
  useEffect(() => {
    if (!isOpen || !guarded) return;
    const previous = document.activeElement as HTMLElement | null;
    const focusable = () => [...(panel.current?.querySelectorAll<HTMLElement>('button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), a[href], [tabindex="0"]') ?? [])].filter(element => element.offsetParent !== null);
    focusable()[0]?.focus();
    const trap = (event: KeyboardEvent) => {
      if (event.key !== 'Tab') return;
      const items = focusable(), first = items[0], last = items.at(-1);
      if (!first) { event.preventDefault(); return; }
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    };
    document.addEventListener('keydown', trap);
    return () => { document.removeEventListener('keydown', trap); previous?.focus(); };
  }, [isOpen, guarded]);
  /* ----- close on ESC ----- */
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if (isOpen && e.key === "Escape") onClose();
    };

    document.addEventListener("keydown", handler);
    return () => document.removeEventListener("keydown", handler);
  }, [onClose, isOpen]);

  return (
    <>
      {/* ---- overlay (click outside) ---- */}
      <div
        className={`
          fixed inset-0 z-40 transition-opacity
          ${isOpen ? "bg-black/30 opacity-100" : "pointer-events-none opacity-0"}
        `}
        onClick={onClose}
        aria-hidden="true"
      />

      {/* ---- drawer (slide‑in from right) ---- */}
      <aside
        ref={panel}
        inert={!isOpen ? true : undefined}
        aria-hidden={!isOpen ? true : undefined}
        className={`
          fixed inset-y-0 right-0 z-50 w-full max-w-md
          bg-card shadow-2xl
          transform transition-transform duration-300 ease-in-out
          ${isOpen ? "translate-x-0" : "translate-x-full"}
        `}
        role="dialog"
        aria-modal="true"
        aria-labelledby="generic-drawer-title"
      >
        {/* Header */}
        <header className="w-full gap-2 flex flex-col sm:flex-row items-center text-center sm:text-start justify-between px-10 py-5 border-b border-border">
          <div>
            <h2 id="generic-drawer-title" className="text-lg font-semibold">
              {title}
            </h2>
            {description && (
              <p className="text-sm text-muted-foreground">{description}</p>
            )}
          </div>
          <Button
            variant="ghost"
            size="sm"
            onClick={onClose}
            className="text-muted-foreground hover:text-accent"
            title="Close"
          >
            <PanelLeftClose className="size-5" />
          </Button>
        </header>

        {/* Content / custom form */}
        <div className="p-4 overflow-y-auto">
          {children}
        </div>
      </aside>
    </>
  );
}
