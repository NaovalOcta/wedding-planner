import { createContext, useContext, useState } from 'react';
import type { ReactElement, ReactNode } from 'react';
import DrawerForm from '@/components/ui/drawer-form';

type OpenOptions = {
    title: string;
    description?: string;
    render: (params: { close: () => void }) => ReactElement;
};
type DrawerFormContextValue = {
    open: (options: OpenOptions) => void;
    close: () => void;
};
const DrawerFormContext = createContext<DrawerFormContextValue | null>(null);

export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [options, setOptions] = useState<OpenOptions | null>(null);
    const close = () => setOptions(null);
    return (
        <DrawerFormContext.Provider value={{ open: setOptions, close }}>
            {children}
            <DrawerForm
                isOpen={options !== null}
                onClose={close}
                title={options?.title ?? ''}
                description={options?.description}
            >
                {options?.render({ close })}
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
