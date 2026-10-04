import {
  createContext,
  useContext,
  useState,
  ReactNode,
  ReactElement,
} from "react";
import DrawerForm from "@/components/ui/drawer-form";

/* -------------------------------------------------------------
   Generic type for any form payload
   ------------------------------------------------------------- */
export type FormPayload = Record<string, unknown>;

/* -------------------------------------------------------------
   Options given to `open()`
   ------------------------------------------------------------- */
interface OpenOptions<T extends FormPayload = FormPayload> {
  /** Header title */
  title: string;
  /** Optional description below the title */
  description?: string;
  /** Render‑callback that receives `close` and returns the JSX form */
  render: (params: {
    /** close the drawer */
    close: () => void;
  }) => ReactElement;
}

/* -------------------------------------------------------------
   Context value – only `open` / `close` are exposed
   ------------------------------------------------------------- */
interface DrawerFormContextValue {
  open: <T extends FormPayload>(opts: OpenOptions<T>) => void;
  close: () => void;
}

/* -------------------------------------------------------------
   Default (no‑op) context – avoids “undefined” errors
   ------------------------------------------------------------- */
const DrawerFormContext = createContext<DrawerFormContextValue>({
  open: () => { },
  close: () => { },
});

/* -------------------------------------------------------------
   Provider – holds the drawer state & renders the GenericDrawer
   ------------------------------------------------------------- */
export function DrawerFormProvider({ children }: { children: ReactNode }) {
  const [isOpen, setIsOpen] = useState(false);
  const [opts, setOpts] = useState<OpenOptions<any> | null>(null);
  const [formData, setFormData] = useState<Record<string, unknown>>({});

  /* ---------- open ---------- */
  const open = <T extends FormPayload>(newOpts: OpenOptions<T>) => {
    setOpts(newOpts);
    setIsOpen(true);
  };
  /* ---------- close ---------- */
  const close = () => setIsOpen(false);

  /* ---------- what we render inside the drawer ---------- */
  const renderContent = () => {
    if (!opts) return null;

    return opts.render({
      close,
    });
  };

  return (
    <DrawerFormContext.Provider value={{ open, close }}>
      {children}
      {/* ---------- GenericDrawer ---------- */}
      <DrawerForm
        isOpen={isOpen}
        onClose={close}
        title={opts?.title ?? ""}
        description={opts?.description}
      >
        {renderContent()}
      </DrawerForm>
    </DrawerFormContext.Provider>
  );
}

/* -------------------------------------------------------------
   Hook used by every component that wants to open a form
   ------------------------------------------------------------- */
export const useDrawerForm = () => useContext(DrawerFormContext);
