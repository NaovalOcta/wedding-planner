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
import { usePage } from '@inertiajs/react';
import DrawerForm from '@/components/ui/drawer-form';
import { createDrawerGuard } from '@/lib/drawer-guard';

export type FormPayload = Record<string, unknown>;
export type DrawerControls = {
    close: () => void;
    complete: () => void;
    isCurrent: () => boolean;
    setGuard: (state: { dirty: boolean; pending: boolean }) => void;
    token: number;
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
const DrawerFormContext = createContext<DrawerFormContextValue>({
    open: () => {},
    close: () => {},
});

export function DrawerFormProvider({ children }: { children: ReactNode }) {
    const [lifecycle] = useState(createDrawerGuard);
    const [opening, setOpening] = useState<{
        options: OpenOptions;
        controls: DrawerControls;
    } | null>(null);
    const openingRef = useRef(opening);
    const page = usePage();
    const confirmDiscard = () =>
        window.confirm('Batal dan buang perubahan yang belum disimpan?');
    const dismiss = (token: number) => {
        if (lifecycle.close(token, confirmDiscard)) {
            openingRef.current = null;
            setOpening(null);
        }
    };
    const complete = useCallback(
        (token: number) => {
            if (lifecycle.complete(token)) {
                openingRef.current = null;
                setOpening(null);
            }
        },
        [lifecycle],
    );
    const close = () => {
        if (openingRef.current) dismiss(openingRef.current.controls.token);
    };
    const open = <T extends FormPayload>(options: OpenOptions<T>) => {
        const previous = openingRef.current;
        if (
            previous &&
            !lifecycle.close(previous.controls.token, confirmDiscard)
        )
            return;
        const token = lifecycle.open(options.guarded);
        const controls: DrawerControls = {
            token,
            close: () => dismiss(token),
            complete: () => complete(token),
            isCurrent: () => lifecycle.isCurrent(token),
            setGuard: (state) => lifecycle.update(token, state),
        };
        const next = { options: options as OpenOptions, controls };
        openingRef.current = next;
        setOpening(next);
    };
    useEffect(() => {
        const current = openingRef.current;
        if (
            current?.options.scopeKey &&
            current.options.scopeKey !== page.props.weddingId
        )
            complete(current.controls.token);
    }, [page.props.weddingId, complete]);
    return (
        <DrawerFormContext.Provider value={{ open, close }}>
            {children}
            <DrawerForm
                isOpen={opening !== null}
                onClose={close}
                title={opening?.options.title ?? ''}
                description={opening?.options.description}
            >
                {opening && (
                    <div key={opening.controls.token}>
                        {opening.options.render(opening.controls)}
                    </div>
                )}
            </DrawerForm>
        </DrawerFormContext.Provider>
    );
}
export const useDrawerForm = () => useContext(DrawerFormContext);
