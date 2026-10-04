import { ReactNode, useEffect } from "react";
import { Button } from "@/components/ui/button";
import { PanelLeftClose } from "lucide-react";
import { DrawerFormProps } from "@/types/project/ui/drawer-form";

export default function DrawerForm({
  isOpen,
  onClose,
  title,
  description,
  children,
}: DrawerFormProps) {
  /* ----- close on ESC ----- */
  useEffect(() => {
    const handler = (e: KeyboardEvent) => {
      if (e.key === "Escape") onClose();
    };

    document.addEventListener("keydown", handler);
    return () => document.removeEventListener("keydown", handler);
  }, [onClose]);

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
