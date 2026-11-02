import { router } from '@inertiajs/react';
import {
    createContext,
    useContext,
    useRef,
    useEffect,
    useState,
    type ReactNode,
    type ReactElement,
} from 'react';
import DrawerForm from '@/components/ui/drawer-form';

export type FormPayload = Record<string, unknown>;
export type DrawerControls = {
    close: () => void;
    protect: (guard: () => 'clean' | 'dirty' | 'pending') => () => void;
    complete: () => void;
};
interface OpenOptions<_T extends FormPayload = FormPayload> {
    title: string;
    description?: string;
    guarded?: boolean;
    render: (params: DrawerControls) => ReactElement;
}
interface DrawerFormContextValue {
    open: <T extends FormPayload>(opts: OpenOptions<T>) => void;
    close: () => void;
}
const DrawerFormContext = createContext<DrawerFormContextValue>({
    open: () => {},
    close: () => {},
});
export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [opening, setOpening] = useState<{
        opts: OpenOptions;
        identity: object;
        key: number;
        path: string;
    } | null>(null);
    const [visible, setVisible] = useState(false);
    const sequence = useRef(0);
    const active = useRef<typeof opening>(null);
    const guard = useRef<(() => 'clean' | 'dirty' | 'pending') | null>(null);
    function dismiss(identity: object): boolean {
        if (active.current?.identity !== identity) return false;
        if (active.current.opts.guarded) {
            const state = guard.current?.() ?? 'clean';
            if (state === 'pending') return false;
            if (
                state === 'dirty' &&
                !window.confirm(
                    'Discard Changes? Pilih Cancel untuk Keep Editing.',
                )
            )
                return false;
            if (
                active.current?.identity !== identity ||
                guard.current?.() === 'pending'
            )
                return false;
        }
        const guarded = active.current.opts.guarded;
        active.current = null;
        guard.current = null;
        setVisible(false);
        if (guarded) setOpening(null);
        return true;
    }
    const close = () => {
        if (active.current) dismiss(active.current.identity);
    };
    const open = <T extends FormPayload>(opts: OpenOptions<T>) => {
        if (active.current && !dismiss(active.current.identity)) return;
        const next = {
            opts,
            identity: {},
            key: opts.guarded ? ++sequence.current : 0,
            path: window.location.pathname,
        };
        active.current = next;
        guard.current = null;
        setOpening(next);
        setVisible(true);
    };
    useEffect(() => {
        const before = router.on('before', (event) => {
            const current = active.current;
            if (
                current?.opts.guarded &&
                event.detail.visit.method === 'get' &&
                event.detail.visit.url.pathname !== current.path
            ) {
                if (!dismiss(current.identity)) event.preventDefault();
            }
        });
        const navigate = router.on('navigate', (event) => {
            const current = active.current;
            if (
                current?.opts.guarded &&
                new URL(event.detail.page.url, window.location.origin)
                    .pathname !== current.path
            ) {
                active.current = null;
                guard.current = null;
                setVisible(false);
                setOpening(null);
            }
        });
        return () => {
            before();
            navigate();
        };
    }, []);
    const controls = (identity: object): DrawerControls => ({
        close: () => {
            dismiss(identity);
        },
        protect: (protection) => {
            if (
                active.current?.identity !== identity ||
                !active.current.opts.guarded
            )
                return () => {};
            guard.current = protection;
            return () => {
                if (
                    active.current?.identity === identity &&
                    guard.current === protection
                )
                    guard.current = null;
            };
        },
        complete: () => {
            if (active.current?.identity !== identity) return;
            active.current = null;
            guard.current = null;
            setVisible(false);
            setOpening(null);
        },
    });
    return (
        <DrawerFormContext.Provider value={{ open, close }}>
            {children}
            <DrawerForm
                isOpen={visible}
                onClose={close}
                title={opening?.opts.title ?? ''}
                description={opening?.opts.description}
                guarded={opening?.opts.guarded}
            >
                {opening && (
                    <div key={opening.key}>
                        {opening.opts.render(controls(opening.identity))}
                    </div>
                )}
            </DrawerForm>
        </DrawerFormContext.Provider>
    );
}
export const useDrawerForm = () => useContext(DrawerFormContext);
