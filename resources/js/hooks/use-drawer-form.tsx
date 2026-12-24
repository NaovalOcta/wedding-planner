import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useRef,
    useState,
    type ReactNode,
    type ReactElement,
} from 'react';
import { router, usePage } from '@inertiajs/react';
import DrawerForm from '@/components/ui/drawer-form';
import { createDrawerGuard } from '@/lib/drawer-guard';

export type FormPayload = Record<string, unknown>;
export type DrawerControls = {
    close: () => void;
    complete: () => void;
    isCurrent: () => boolean;
    setGuard: (state: { dirty: boolean; pending: boolean }) => void;
    token: number;
    protect: (supplier: () => 'clean' | 'dirty' | 'pending') => () => void;
};
interface OpenOptions<T extends FormPayload = FormPayload> {
    title: string;
    description?: string;
    guarded?: boolean;
    scopeKey?: string;
    render: (params: DrawerControls & { payload?: T }) => ReactElement;
}
interface DrawerFormContextValue {
    open: <T extends FormPayload>(options: OpenOptions<T>) => void;
    close: () => void;
}
interface DrawerOpening {
    title: string;
    description?: string;
    guarded?: boolean;
    scopeKey?: string;
    path: string;
    controls: DrawerControls;
    render: () => ReactElement;
}

function matchesPage(
    opening: DrawerOpening,
    url: string,
    weddingId: unknown,
): boolean {
    return (
        (!opening.guarded ||
            opening.path === new URL(url, window.location.origin).pathname) &&
        (opening.scopeKey === undefined || opening.scopeKey === weddingId)
    );
}

const DrawerFormContext = createContext<DrawerFormContextValue>({
    open: () => {},
    close: () => {},
});

export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [lifecycle] = useState(createDrawerGuard);
    const [opening, setOpening] = useState<DrawerOpening | null>(null);
    const [visible, setVisible] = useState(false);
    const active = useRef<DrawerOpening | null>(null);
    const page = usePage();
    // Inertia can render the next page before its navigate event clears the opening.
    const pageOpening =
        opening && matchesPage(opening, page.url, page.props.weddingId)
            ? opening
            : null;

    const dismiss = useCallback(
        (token: number) => {
            const current = active.current;
            if (current?.controls.token !== token) return false;
            const closed = lifecycle.close(token, () =>
                window.confirm(
                    current.scopeKey === undefined
                        ? 'Discard Changes? Pilih Cancel untuk Keep Editing.'
                        : 'Batal dan buang perubahan yang belum disimpan?',
                ),
            );
            if (!closed) return false;

            active.current = null;
            setVisible(false);
            if (current.guarded) setOpening(null);
            return true;
        },
        [lifecycle],
    );

    const complete = useCallback(
        (token: number) => {
            if (!lifecycle.complete(token)) return;
            active.current = null;
            setVisible(false);
            setOpening(null);
        },
        [lifecycle],
    );

    const close = () => {
        if (active.current) dismiss(active.current.controls.token);
    };
    const open = <T extends FormPayload>(options: OpenOptions<T>) => {
        const previous = active.current;
        if (previous && !dismiss(previous.controls.token)) return;
        const token = lifecycle.open(options.guarded);
        const controls: DrawerControls = {
            token,
            close: () => {
                dismiss(token);
            },
            complete: () => complete(token),
            isCurrent: () => lifecycle.isCurrent(token),
            setGuard: (state) => lifecycle.update(token, state),
            protect: (supplier) => lifecycle.protect(token, supplier),
        };
        const next = {
            title: options.title,
            description: options.description,
            guarded: options.guarded,
            scopeKey: options.scopeKey,
            path: window.location.pathname,
            controls,
            render: () => options.render(controls),
        };
        active.current = next;
        setOpening(next);
        setVisible(true);
    };

    useEffect(() => {
        const before = router.on('before', (event) => {
            const current = active.current;
            if (
                current?.guarded &&
                event.detail.visit.method === 'get' &&
                event.detail.visit.url.pathname !== current.path &&
                !dismiss(current.controls.token)
            ) {
                event.preventDefault();
            }
        });
        const navigate = router.on('navigate', (event) => {
            const current = active.current;
            if (
                current &&
                !matchesPage(
                    current,
                    event.detail.page.url,
                    event.detail.page.props.weddingId,
                )
            ) {
                complete(current.controls.token);
            }
        });
        return () => {
            before();
            navigate();
        };
    }, [complete, dismiss]);

    useEffect(() => {
        if (opening && !pageOpening) {
            complete(opening.controls.token);
        }
    }, [opening, pageOpening, complete]);
    return (
        <DrawerFormContext.Provider value={{ open, close }}>
            {children}
            <DrawerForm
                isOpen={visible && pageOpening !== null}
                onClose={close}
                title={pageOpening?.title ?? ''}
                description={pageOpening?.description}
                guarded={pageOpening?.guarded}
            >
                {pageOpening && (
                    <div key={pageOpening.guarded ? pageOpening.controls.token : 0}>
                        {pageOpening.render()}
                    </div>
                )}
            </DrawerForm>
        </DrawerFormContext.Provider>
    );
}
export const useDrawerForm = () => useContext(DrawerFormContext);
