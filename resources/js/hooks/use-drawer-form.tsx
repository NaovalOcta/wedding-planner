import { createContext, useContext, useRef, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import DrawerForm from '@/components/ui/drawer-form';

type OpenOptions = {
    title: string;
    description?: string;
    canDismiss?: () => boolean;
    render: (params: {
        close: () => void;
        dismiss: () => void;
    }) => ReactElement;
};
type DrawerFormContextValue = {
    open: (options: OpenOptions) => void;
    close: () => void;
};
const DrawerFormContext = createContext<DrawerFormContextValue | null>(null);

export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [options, setOptions] = useState<
        (OpenOptions & { identity: number }) | null
    >(null);
    const active = useRef<typeof options>(null);
    const sequence = useRef(0);
    const close = () => {
        active.current = null;
        setOptions(null);
    };
    const open = (next: OpenOptions) => {
        const opening = { ...next, identity: ++sequence.current };
        active.current = opening;
        setOptions(opening);
    };
    const closeOpening = (identity: number) => {
        if (active.current?.identity === identity) {
            close();
        }
    };
    const dismissOpening = (identity: number) => {
        if (
            active.current?.identity === identity &&
            (active.current.canDismiss?.() ?? true)
        ) {
            closeOpening(identity);
        }
    };
    return (
        <DrawerFormContext.Provider value={{ open, close }}>
            {children}
            <DrawerForm
                isOpen={options !== null}
                onClose={() => {
                    if (options) {
                        dismissOpening(options.identity);
                    }
                }}
                title={options?.title ?? ''}
                description={options?.description}
            >
                {options && (
                    <div key={options.identity}>
                        {options.render({
                            close: () => closeOpening(options.identity),
                            dismiss: () => dismissOpening(options.identity),
                        })}
                    </div>
                )}
            </DrawerForm>
        </DrawerFormContext.Provider>
    );
}

export function useDrawerForm() {
    const context = useContext(DrawerFormContext);
    if (!context) {
        throw new Error('Drawer forms require DrawerFormProvider.');
    }
    return context;
}
