import { TriangleAlert } from 'lucide-react';
import { useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    WEDDING_RESET_CONFIRMATION,
    WEDDING_RESET_PRESERVED,
    WEDDING_RESET_REMOVALS,
    weddingResetSubmitDisabled,
} from '@/lib/wedding-reset';

type WeddingResetDialogProps = {
    canReset: boolean;
    /** Server-authorized endpoint; nothing renders unless both props are set. */
    resetTarget: string | null;
    /** Exact planning cycle snapshot the form must echo back. */
    expectedCycle: string;
    weddingName: string;
    /** Test seam: render with the dialog already open (unused in production flows). */
    defaultOpen?: boolean;
};

/**
 * Controlled Wedding Reset dialog. The component renders the trigger only
 * when the server grants the capability; the server independently re-checks
 * authorization, confirmation, and the epoch on every request. Nothing here
 * enables a reset before the approved activation gate.
 */
export default function WeddingResetDialog({
    canReset,
    resetTarget,
    expectedCycle,
    weddingName,
    defaultOpen = false,
}: WeddingResetDialogProps) {
    const [open, setOpen] = useState(defaultOpen);
    const triggerRef = useRef<HTMLButtonElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const form = useForm({
        confirmation: '',
        expected_cycle: expectedCycle,
    });

    if (!canReset || !resetTarget) {
        return null;
    }

    const disabled = weddingResetSubmitDisabled({
        confirmation: form.data.confirmation,
        expectedCycle,
        processing: form.processing,
    });

    const close = () => {
        if (form.processing) {
            return;
        }
        setOpen(false);
        setSubmitError(null);
        form.resetAndClearErrors();
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        if (disabled) {
            return;
        }
        setSubmitError(null);
        form.post(resetTarget, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
            },
            onError: (errors) => {
                const stale = errors?.expected_cycle;
                setSubmitError(
                    typeof stale === 'string' && stale !== ''
                        ? stale
                        : 'Reset tidak dapat diproses. Siklus perencanaan mungkin sudah berubah — muat ulang halaman sebelum mencoba lagi.',
                );
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setOpen(true);
                    return;
                }
                close();
            }}
        >
            <DialogTrigger asChild>
                <Button ref={triggerRef} type="button" variant="destructive">
                    <TriangleAlert className="size-4" />
                    Reset Wedding
                </Button>
            </DialogTrigger>
            <DialogContent
                className="max-w-[calc(100%-2rem)] sm:max-w-lg"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    inputRef.current?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>Reset Wedding “{weddingName}”?</DialogTitle>
                    <DialogDescription>
                        Tindakan ini menghapus seluruh siklus perencanaan saat
                        ini dan tidak dapat dibatalkan.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-3 text-sm">
                        <div>
                            <p className="font-medium text-destructive">
                                Yang akan dihapus:
                            </p>
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {WEDDING_RESET_REMOVALS.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </div>
                        <div>
                            <p className="font-medium">
                                Yang tetap dipertahankan:
                            </p>
                            <ul className="mt-1 list-disc space-y-1 pl-5">
                                {WEDDING_RESET_PRESERVED.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </div>
                        <p className="text-muted-foreground">
                            Setelah reset, Wedding akan memerlukan onboarding
                            ulang di root yang sama. Undangan lama tidak akan
                            berlaku lagi.
                        </p>
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="wedding-reset-confirmation">
                            Ketik “{WEDDING_RESET_CONFIRMATION}” untuk melanjutkan
                        </Label>
                        <Input
                            id="wedding-reset-confirmation"
                            ref={inputRef}
                            name="confirmation"
                            autoComplete="off"
                            autoCapitalize="characters"
                            spellCheck={false}
                            value={form.data.confirmation}
                            disabled={form.processing}
                            aria-invalid={Boolean(
                                form.errors.confirmation ?? submitError,
                            )}
                            aria-describedby="wedding-reset-confirmation-error"
                            onChange={(event) =>
                                form.setData('confirmation', event.target.value)
                            }
                        />
                        <InputError
                            id="wedding-reset-confirmation-error"
                            message={
                                form.errors.confirmation ?? submitError ?? undefined
                            }
                        />
                        <InputError
                            id="wedding-reset-expected-cycle-error"
                            message={form.errors.expected_cycle}
                        />
                    </div>
                    <input
                        type="hidden"
                        name="expected_cycle"
                        value={expectedCycle}
                        readOnly
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={close}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={disabled}
                        >
                            {form.processing && <Spinner />}
                            {form.processing ? 'Mereset…' : 'Reset Wedding'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
