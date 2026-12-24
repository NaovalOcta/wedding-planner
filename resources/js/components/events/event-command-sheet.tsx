import type { ReactNode } from 'react';
import { AlertTriangle, Loader2 } from 'lucide-react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Button } from '@/components/ui/button';
import type { EventCommandState } from '@/hooks/use-event-command';

type EventCommandSheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    dirty: boolean;
    state: EventCommandState;
    onConfirmWarning: () => void;
    onBackToEditor: () => void;
    onReviewLatest?: () => void;
    onReset?: () => void;
    requireFreshDraft?: boolean;
    children: ReactNode;
};

/**
 * Single Sheet for the Event command surface. The challenge view and the
 * editor view swap inside one dialog so the focus trap stays singular; the
 * confirmation never fires without an explicit second consent.
 */
export function EventCommandSheet({
    open,
    onOpenChange,
    title,
    description,
    dirty,
    state,
    onConfirmWarning,
    onBackToEditor,
    onReviewLatest,
    onReset,
    requireFreshDraft = false,
    children,
}: EventCommandSheetProps) {
    const pending = state.phase === 'submitting';
    const challenging = state.phase === 'warning';

    const requestClose = () => {
        if (pending) {
            return;
        }
        if (challenging) {
            // Backing out of a challenge restores the draft untouched.
            onBackToEditor();
            return;
        }
        if (
            dirty &&
            !window.confirm('Batalkan dan buang perubahan yang belum disimpan?')
        ) {
            return;
        }
        onOpenChange(false);
    };

    return (
        <Sheet
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    requestClose();
                } else {
                    onOpenChange(true);
                }
            }}
        >
            <SheetContent
                side="right"
                className="flex w-full flex-col gap-0 sm:max-w-md"
                aria-describedby={undefined}
            >
                <SheetHeader className="border-border border-b p-5">
                    <SheetTitle className="text-xl">{title}</SheetTitle>
                    {description ? (
                        <SheetDescription>{description}</SheetDescription>
                    ) : null}
                </SheetHeader>
                <div className="min-h-0 flex-1 overflow-y-auto p-5">
                    <div aria-live="assertive">
                        {state.phase === 'invalid' &&
                        Object.keys(state.errors).length > 0 ? (
                            <div
                                role="alert"
                                className="border-destructive/40 bg-destructive/10 text-destructive mb-4 rounded-lg border p-3 text-sm"
                            >
                                <p className="font-medium">
                                    Periksa kembali isian Anda:
                                </p>
                                <ul className="mt-1 list-inside list-disc">
                                    {Object.entries(state.errors).map(
                                        ([key, message]) => (
                                            <li key={key}>
                                                <span className="font-medium">
                                                    {key}:
                                                </span>{' '}
                                                {message}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            </div>
                        ) : null}
                        {state.phase === 'conflict' ||
                        state.phase === 'cycle' ||
                        state.phase === 'uncertain' ? (
                            <div
                                role="alert"
                                className="border-destructive/40 bg-destructive/10 text-destructive mb-4 space-y-3 rounded-lg border p-3 text-sm"
                            >
                                <p className="font-medium">
                                    {state.phase === 'conflict'
                                        ? 'Data Event berubah di server.'
                                        : state.phase === 'cycle'
                                          ? 'Planning cycle Wedding berubah.'
                                          : 'Hasil penyimpanan belum diketahui.'}
                                </p>
                                {state.message ? <p>{state.message}</p> : null}
                                <div className="flex flex-wrap gap-2">
                                    {onReviewLatest ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={onReviewLatest}
                                        >
                                            Muat data terbaru
                                        </Button>
                                    ) : null}
                                    {onReset ? (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={requireFreshDraft ? requestClose : onReset}
                                        >
                                            Tutup panel
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        ) : null}
                    </div>
                    {challenging ? (
                        <div
                            className="space-y-4"
                            role="dialog"
                            aria-label="Konfirmasi peringatan"
                        >
                            <div className="flex items-start gap-3 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4">
                                <AlertTriangle
                                    className="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400"
                                    aria-hidden="true"
                                />
                                <div className="space-y-2">
                                    <p className="font-medium text-amber-800 dark:text-amber-300">
                                        Konfirmasi peringatan dari server
                                    </p>
                                    <p className="text-sm text-amber-800/90 dark:text-amber-300/90">
                                        Peringatan berikut dihitung dari data
                                        terbaru. Tidak ada data tersimpan
                                        sebelum Anda menyetujui.
                                    </p>
                                    <ul className="list-inside list-disc space-y-1 text-sm text-amber-800 dark:text-amber-300">
                                        {state.confirmation?.warnings.map(
                                            (warning, index) => (
                                                <li
                                                    key={`${warning.code}-${index}`}
                                                >
                                                    <code className="rounded bg-black/5 px-1 text-xs dark:bg-white/10">
                                                        {warning.code}
                                                    </code>{' '}
                                                    {warning.message}
                                                    {warning.related_ids
                                                        .length > 0 ? (
                                                        <span className="text-amber-900/80 dark:text-amber-200/80">
                                                            {' '}
                                                            (terkait ID:{' '}
                                                            {warning.related_ids.join(
                                                                ', ',
                                                            )}
                                                            )
                                                        </span>
                                                    ) : null}
                                                </li>
                                            ),
                                        )}
                                    </ul>
                                </div>
                            </div>
                            <div className="border-border flex flex-wrap justify-end gap-2 border-t pt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onBackToEditor}
                                    disabled={pending}
                                >
                                    Kembali perbaiki
                                </Button>
                                <Button
                                    type="button"
                                    onClick={onConfirmWarning}
                                    disabled={pending}
                                >
                                    {pending ? (
                                        <Loader2
                                            className="size-4 animate-spin"
                                            aria-hidden="true"
                                        />
                                    ) : null}
                                    Tetap simpan dengan peringatan
                                </Button>
                            </div>
                        </div>
                    ) : null}
                    <fieldset
                        className="min-w-0"
                        hidden={challenging}
                        aria-hidden={challenging}
                        disabled={requireFreshDraft && ['conflict', 'cycle', 'uncertain'].includes(state.phase)}
                    >
                        {children}
                    </fieldset>
                </div>
            </SheetContent>
        </Sheet>
    );
}
