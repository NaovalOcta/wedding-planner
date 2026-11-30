import { useState, type FormEvent } from 'react';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Button } from '@/components/ui/button';
import { TextArea } from '@/components/ui/input-text-area';
import { Loader2, RotateCcw, Trash2, XCircle } from 'lucide-react';
import type { EventCommand } from '@/lib/event-commands';
import type { EventWire } from '@/types/events';

type EventLifecycleActionsProps = {
    event: EventWire;
    pending: boolean;
    errors: Record<string, string>;
    execute: (command: EventCommand, fields?: Record<string, unknown>) => void;
};

/**
 * Cancel / reopen / delete / restore affordances driven purely by the
 * server-provided permission flags. Delete explains that the server decides
 * hard vs soft based on dependency checks after an explicit confirmation.
 */
export default function EventLifecycleActions({
    event,
    pending,
    errors,
    execute,
}: EventLifecycleActionsProps) {
    const [cancelOpen, setCancelOpen] = useState(false);
    const [reason, setReason] = useState('');
    const deleted = event.deleted_at !== null;

    const submitCancel = (formEvent: FormEvent) => {
        formEvent.preventDefault();
        if (pending) {
            return;
        }
        const trimmed = reason.trim();
        execute(
            { kind: 'cancel', event: event.id },
            trimmed === '' ? {} : { cancellation_reason: trimmed },
        );
        setCancelOpen(false);
        setReason('');
    };

    if (deleted) {
        return event.permissions.restore ? (
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={pending}
                onClick={() => {
                    if (
                        window.confirm(
                            `Pulihkan event "${event.title}" dari sampah?`,
                        )
                    ) {
                        execute({ kind: 'restore', deletedEvent: event.id });
                    }
                }}
            >
                {pending ? (
                    <Loader2
                        className="size-4 animate-spin"
                        aria-hidden="true"
                    />
                ) : (
                    <RotateCcw className="size-4" aria-hidden="true" />
                )}
                Restore Event
            </Button>
        ) : null;
    }

    return (
        <div className="flex flex-wrap gap-2">
            {event.permissions.cancel ? (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={pending}
                    onClick={() => setCancelOpen(true)}
                >
                    <XCircle className="size-4" aria-hidden="true" />
                    Cancel Event
                </Button>
            ) : null}
            {event.permissions.reopen ? (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={pending}
                    onClick={() => {
                        if (
                            window.confirm(
                                `Buka kembali event "${event.title}" menjadi Draft? Alasan pembatalan akan dihapus.`,
                            )
                        ) {
                            execute({ kind: 'reopen', event: event.id });
                        }
                    }}
                >
                    <RotateCcw className="size-4" aria-hidden="true" />
                    Reopen Event
                </Button>
            ) : null}
            {event.permissions.delete ? (
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    disabled={pending}
                    onClick={() => {
                        if (
                            window.confirm(
                                `Hapus event "${event.title}"?\n\nServer menentukan hasilnya setelah memeriksa ketergantungan: hard delete bila tidak ada relasi, soft delete bila masih ada ketergantungan. Rundown tidak dihapus otomatis.`,
                            )
                        ) {
                            execute(
                                { kind: 'delete', event: event.id },
                                { confirmed: true },
                            );
                        }
                    }}
                >
                    <Trash2 className="size-4" aria-hidden="true" />
                    Delete Event
                </Button>
            ) : null}
            <Sheet
                open={cancelOpen}
                onOpenChange={(next) => {
                    if (!pending) setCancelOpen(next);
                }}
            >
                <SheetContent
                    side="right"
                    className="flex flex-col gap-0 sm:max-w-md"
                >
                    <SheetHeader className="border-border border-b p-5">
                        <SheetTitle className="text-xl">
                            Cancel Event
                        </SheetTitle>
                        <SheetDescription>
                            Event "{event.title}" akan dibatalkan. Item Rundown
                            dan relasi lain dipertahankan.
                        </SheetDescription>
                    </SheetHeader>
                    <form
                        onSubmit={submitCancel}
                        className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-5"
                    >
                        <div>
                            <label
                                htmlFor="cancellation-reason"
                                className="mb-1 block text-sm font-medium"
                            >
                                Alasan pembatalan (opsional)
                            </label>
                            <TextArea
                                id="cancellation-reason"
                                name="cancellation_reason"
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                placeholder="Contoh: pernikahan diundur"
                                rows={4}
                                aria-invalid={
                                    errors.cancellation_reason
                                        ? true
                                        : undefined
                                }
                                aria-describedby={
                                    errors.cancellation_reason
                                        ? 'cancellation-reason-error'
                                        : undefined
                                }
                            />
                            {errors.cancellation_reason ? (
                                <p
                                    id="cancellation-reason-error"
                                    role="alert"
                                    className="text-destructive mt-1 text-sm"
                                >
                                    {errors.cancellation_reason}
                                </p>
                            ) : null}
                        </div>
                        <div className="border-border flex justify-end gap-2 border-t pt-4">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pending}
                                onClick={() => setCancelOpen(false)}
                            >
                                Kembali
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={pending}
                            >
                                {pending ? (
                                    <Loader2
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                ) : null}
                                Batalkan Event
                            </Button>
                        </div>
                    </form>
                </SheetContent>
            </Sheet>
        </div>
    );
}
