import {
    createContext,
    Fragment,
    useCallback,
    useContext,
    useRef,
    useState,
} from 'react';
import type { ReactElement, ReactNode } from 'react';
import DrawerForm from '@/components/ui/drawer-form';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { drawerDismissDecision } from '@/lib/drawer-dismiss';

type OpenOptions = {
    title: string;
    description?: string;
    appearance?: 'ctm';
    render: (params: {
        close: () => void;
        complete: () => void;
    }) => ReactElement;
};
type Guard = () => { dirty: boolean; pending: boolean };
type DrawerFormContextValue = {
    open: (options: OpenOptions) => void;
    close: () => void;
    registerGuard: (guard: Guard) => () => void;
};
const DrawerFormContext = createContext<DrawerFormContextValue | null>(null);

export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [options, setOptions] = useState<OpenOptions | null>(null);
    const [confirmation, setConfirmation] = useState<number | null>(null);
    const active = useRef(0);
    const guard = useRef<{ id: number; read: Guard } | null>(null);
    const complete = useCallback((id: number) => {
        if (active.current !== id) return;
        active.current += 1;
        guard.current = null;
        setConfirmation(null);
        setOptions(null);
    }, []);
    const requestClose = useCallback(
        (id: number) => {
            if (active.current !== id) return;
            const state =
                guard.current?.id === id
                    ? guard.current.read()
                    : { dirty: false, pending: false };
            const decision = drawerDismissDecision(state.dirty, state.pending);
            if (decision === 'confirm') setConfirmation(id);
            else if (decision === 'close') complete(id);
        },
        [complete],
    );
    const registerGuard = useCallback((read: Guard) => {
        const id = active.current;
        guard.current = { id, read };
        return () => {
            if (guard.current?.id === id && guard.current.read === read)
                guard.current = null;
        };
    }, []);
    const open = useCallback((next: OpenOptions) => {
        active.current += 1;
        guard.current = null;
        setConfirmation(null);
        setOptions(next);
    }, []);
    const id = active.current;
    const close = () => requestClose(id);
    return (
        <DrawerFormContext.Provider value={{ open, close, registerGuard }}>
            {children}
            <DrawerForm
                isOpen={options !== null}
                onClose={close}
                title={options?.title ?? ''}
                description={options?.description}
                appearance={options?.appearance}
            >
                {options && (
                    <Fragment key={id}>
                        {options.render({
                            close,
                            complete: () => complete(id),
                        })}
                    </Fragment>
                )}
            </DrawerForm>
            <Dialog
                open={confirmation !== null}
                onOpenChange={(isOpen) => {
                    if (!isOpen) setConfirmation(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Buang perubahan?</DialogTitle>
                        <DialogDescription>
                            Perubahan yang belum disimpan akan hilang.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirmation(null)}
                        >
                            Tetap Mengedit
                        </Button>
                        <Button
                            onClick={() => {
                                if (
                                    confirmation !== null &&
                                    !(
                                        guard.current?.id === confirmation &&
                                        guard.current.read().pending
                                    )
                                )
                                    complete(confirmation);
                            }}
                        >
                            Buang Perubahan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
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
