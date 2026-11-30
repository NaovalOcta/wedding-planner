import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { fromWibInput, toWibInput } from '@/lib/event-datetime';
import type { EventWire, RundownWire } from '@/types/events';

export type RescheduleChildDraft = {
    id: number;
    start_at: string;
    end_at: string;
};

type ServerTimes = { start_at: string | null; end_at: string | null };

function wibInputToPayload(value: string): string | null {
    const parsed = fromWibInput(value);
    if (!parsed.ok) {
        throw new TypeError(`Invalid Jakarta datetime input: ${value}`);
    }

    return parsed.value;
}

/**
 * Emit a coordinated payload: parent keys only when the parent changed, one
 * rundown_items entry per changed child with both time keys. Pure — throws
 * on an invalid pair instead of dropping user input silently.
 */
export function buildReschedulePayload(
    serverParent: ServerTimes,
    parentDraft: { start_at: string; end_at: string },
    serverChildren: RundownWire[],
    childDrafts: RescheduleChildDraft[],
): Record<string, unknown> {
    const payload: Record<string, unknown> = {};

    const serverParentStart = toWibInput(serverParent.start_at ?? null);
    const serverParentEnd = toWibInput(serverParent.end_at ?? null);
    if (
        parentDraft.start_at !== serverParentStart ||
        parentDraft.end_at !== serverParentEnd
    ) {
        validatePair(parentDraft.start_at, parentDraft.end_at, 'parent');
        payload.start_at = wibInputToPayload(parentDraft.start_at);
        payload.end_at = wibInputToPayload(parentDraft.end_at);
    }

    const items: {
        id: number;
        start_at: string | null;
        end_at: string | null;
    }[] = [];
    for (const draft of childDrafts) {
        const child = serverChildren.find(
            (candidate) => candidate.id === draft.id,
        );
        if (!child) {
            throw new TypeError(
                `Child ${draft.id} is not part of the submitted snapshot.`,
            );
        }
        const serverStart = toWibInput(child.start_at ?? null);
        const serverEnd = toWibInput(child.end_at ?? null);
        if (draft.start_at === serverStart && draft.end_at === serverEnd) {
            continue;
        }
        validatePair(draft.start_at, draft.end_at, `child ${draft.id}`);
        items.push({
            id: draft.id,
            start_at: wibInputToPayload(draft.start_at),
            end_at: wibInputToPayload(draft.end_at),
        });
    }
    if (items.length > 0) {
        payload.rundown_items = items;
    }

    return payload;
}

function validatePair(start: string, end: string, label: string): void {
    if ((start === '') !== (end === '')) {
        throw new TypeError(`${label}: isi keduanya atau kosongkan keduanya.`);
    }
    if (start === '') {
        return;
    }
    const startWib = wibInputToPayload(start);
    const endWib = wibInputToPayload(end);
    if (startWib !== null && endWib !== null && endWib <= startWib) {
        throw new TypeError(
            `${label}: waktu selesai harus setelah waktu mulai.`,
        );
    }
}

export type RescheduleErrorMapping = {
    /** Errors safely attributable to a child by its id. */
    childErrors: Record<number, Record<string, string>>;
    /** Ambiguous (submitted index colliding with a retained id) or unrecognized nested keys. */
    summary: string[];
    /** Everything else (parent-level, conflict, cycle, …), keyed as received. */
    other: Record<string, string>;
};

const NESTED_PATTERN = /^rundown_items\.(\d+)\.([a-z_]+)$/;

/**
 * Split Laravel's nested `rundown_items.{segment}.{field}` errors. The
 * server uses the submitted payload index for submitted children and the
 * child id for retained children; when a segment matches both, it lands in
 * the summary instead of guessing a field.
 */
export function mapRescheduleErrors(
    errors: Record<string, string>,
    submitted: { id: number }[],
    childIds: number[],
): RescheduleErrorMapping {
    const childErrors: Record<number, Record<string, string>> = {};
    const summary: string[] = [];
    const other: Record<string, string> = {};

    for (const [key, message] of Object.entries(errors)) {
        const match = NESTED_PATTERN.exec(key);
        if (!match) {
            other[key] = message;
            continue;
        }
        const [, rawSegment, field] = match;
        const segment = Number(rawSegment);
        const validIndex = segment < submitted.length;
        const isRetainedChild = childIds.includes(segment);
        const segmentMatchesBoth = validIndex && isRetainedChild;

        if (segmentMatchesBoth) {
            summary.push(`${key}: ${message}`);
            continue;
        }
        if (validIndex) {
            const childId = submitted[segment].id;
            (childErrors[childId] ??= {})[field] = message;
            continue;
        }
        if (isRetainedChild) {
            (childErrors[segment] ??= {})[field] = message;
            continue;
        }
        summary.push(`${key}: ${message}`);
    }

    return { childErrors, summary, other };
}

type EventRescheduleFormProps = {
    event: EventWire;
    rundown: {
        scheduled: RundownWire[];
        unscheduled: RundownWire[];
    };
    pending: boolean;
    errors: Record<string, string>;
    onSubmit: (fields: Record<string, unknown>) => void;
    onCancel: () => void;
    onDirtyChange?: (dirty: boolean) => void;
};

export default function EventRescheduleForm({
    event,
    rundown,
    pending,
    errors,
    onSubmit,
    onCancel,
    onDirtyChange,
}: EventRescheduleFormProps) {
    const allChildren = useMemo(
        () => [...rundown.scheduled, ...rundown.unscheduled],
        [rundown.scheduled, rundown.unscheduled],
    );
    const initialParent = {
        start_at: toWibInput(event.start_at ?? null),
        end_at: toWibInput(event.end_at ?? null),
    };
    const [parentDraft, setParentDraft] = useState(initialParent);
    const [childDrafts, setChildDrafts] = useState<RescheduleChildDraft[]>(() =>
        allChildren.map((child) => ({
            id: child.id,
            start_at: toWibInput(child.start_at ?? null),
            end_at: toWibInput(child.end_at ?? null),
        })),
    );
    const [submittedSnapshot, setSubmittedSnapshot] = useState<
        { id: number }[]
    >([]);
    const [localError, setLocalError] = useState<string | null>(null);

    const dirty =
        parentDraft.start_at !== initialParent.start_at ||
        parentDraft.end_at !== initialParent.end_at ||
        childDrafts.some((draft) => {
            const child = allChildren.find(
                (candidate) => candidate.id === draft.id,
            );

            return (
                child &&
                (draft.start_at !== toWibInput(child.start_at ?? null) ||
                    draft.end_at !== toWibInput(child.end_at ?? null))
            );
        });

    useEffect(() => {
        onDirtyChange?.(dirty);
    }, [dirty, onDirtyChange]);

    const mapped = mapRescheduleErrors(
        errors,
        submittedSnapshot,
        allChildren.map((child) => child.id),
    );

    const submit = (formEvent: FormEvent) => {
        formEvent.preventDefault();
        if (pending) {
            return;
        }
        try {
            const payload = buildReschedulePayload(
                {
                    start_at: event.start_at ?? null,
                    end_at: event.end_at ?? null,
                },
                parentDraft,
                allChildren,
                childDrafts,
            );
            setLocalError(null);
            setSubmittedSnapshot(
                (
                    (payload.rundown_items as { id: number }[] | undefined) ??
                    []
                ).map((item) => ({ id: item.id })),
            );
            onSubmit(payload);
        } catch (error) {
            setLocalError(
                error instanceof TypeError
                    ? error.message
                    : 'Jadwal tidak valid.',
            );
        }
    };

    const childError = (id: number, field: string) =>
        mapped.childErrors[id]?.[field];

    return (
        <form className="space-y-5" onSubmit={submit} noValidate>
            <p className="text-muted-foreground text-sm">
                Ubah waktu parent dan/atau item rundown dalam satu tindakan
                atomik. Kosongkan pasangan waktu untuk item atau parent yang
                belum dijadwalkan.
            </p>
            <fieldset className="border-border space-y-2 rounded-xl border p-4">
                <legend className="text-foreground px-1 text-sm font-semibold">
                    Event
                </legend>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label
                            htmlFor="reschedule-parent-start"
                            className="mb-1 block text-sm font-medium"
                        >
                            Start (WIB)
                        </label>
                        <Input
                            id="reschedule-parent-start"
                            type="datetime-local"
                            step={1}
                            value={parentDraft.start_at}
                            onChange={(domEvent) =>
                                setParentDraft((current) => ({
                                    ...current,
                                    start_at: domEvent.target.value,
                                }))
                            }
                            aria-invalid={
                                mapped.other.start_at ? true : undefined
                            }
                        />
                    </div>
                    <div>
                        <label
                            htmlFor="reschedule-parent-end"
                            className="mb-1 block text-sm font-medium"
                        >
                            End (WIB)
                        </label>
                        <Input
                            id="reschedule-parent-end"
                            type="datetime-local"
                            step={1}
                            value={parentDraft.end_at}
                            onChange={(domEvent) =>
                                setParentDraft((current) => ({
                                    ...current,
                                    end_at: domEvent.target.value,
                                }))
                            }
                            aria-invalid={
                                mapped.other.end_at ? true : undefined
                            }
                        />
                    </div>
                </div>
                {mapped.other.start_at ? (
                    <p role="alert" className="text-destructive text-sm">
                        {mapped.other.start_at}
                    </p>
                ) : null}
                {mapped.other.end_at ? (
                    <p role="alert" className="text-destructive text-sm">
                        {mapped.other.end_at}
                    </p>
                ) : null}
            </fieldset>
            <div className="space-y-3">
                <h3 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                    Item Rundown
                </h3>
                {allChildren.length === 0 ? (
                    <p className="border-border text-muted-foreground rounded-lg border border-dashed p-4 text-sm">
                        Belum ada item rundown.
                    </p>
                ) : (
                    allChildren.map((child) => {
                        const draft = childDrafts.find(
                            (candidate) => candidate.id === child.id,
                        );
                        if (!draft) {
                            return null;
                        }

                        return (
                            <fieldset
                                key={child.id}
                                className="border-border space-y-2 rounded-lg border p-3"
                            >
                                <legend className="px-1 text-sm font-medium">
                                    {child.activity_name}
                                </legend>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div>
                                        <label
                                            htmlFor={`reschedule-child-${child.id}-start`}
                                            className="text-muted-foreground mb-1 block text-xs font-medium"
                                        >
                                            Start (WIB)
                                        </label>
                                        <Input
                                            id={`reschedule-child-${child.id}-start`}
                                            type="datetime-local"
                                            step={1}
                                            value={draft.start_at}
                                            onChange={(domEvent) =>
                                                setChildDrafts((current) =>
                                                    current.map((candidate) =>
                                                        candidate.id ===
                                                        child.id
                                                            ? {
                                                                  ...candidate,
                                                                  start_at:
                                                                      domEvent
                                                                          .target
                                                                          .value,
                                                              }
                                                            : candidate,
                                                    ),
                                                )
                                            }
                                            aria-invalid={
                                                childError(child.id, 'start_at')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                        {childError(child.id, 'start_at') ? (
                                            <p
                                                role="alert"
                                                className="text-destructive mt-1 text-xs"
                                            >
                                                {childError(
                                                    child.id,
                                                    'start_at',
                                                )}
                                            </p>
                                        ) : null}
                                    </div>
                                    <div>
                                        <label
                                            htmlFor={`reschedule-child-${child.id}-end`}
                                            className="text-muted-foreground mb-1 block text-xs font-medium"
                                        >
                                            End (WIB)
                                        </label>
                                        <Input
                                            id={`reschedule-child-${child.id}-end`}
                                            type="datetime-local"
                                            step={1}
                                            value={draft.end_at}
                                            onChange={(domEvent) =>
                                                setChildDrafts((current) =>
                                                    current.map((candidate) =>
                                                        candidate.id ===
                                                        child.id
                                                            ? {
                                                                  ...candidate,
                                                                  end_at: domEvent
                                                                      .target
                                                                      .value,
                                                              }
                                                            : candidate,
                                                    ),
                                                )
                                            }
                                            aria-invalid={
                                                childError(child.id, 'end_at')
                                                    ? true
                                                    : undefined
                                            }
                                        />
                                        {childError(child.id, 'end_at') ? (
                                            <p
                                                role="alert"
                                                className="text-destructive mt-1 text-xs"
                                            >
                                                {childError(child.id, 'end_at')}
                                            </p>
                                        ) : null}
                                    </div>
                                </div>
                            </fieldset>
                        );
                    })
                )}
            </div>
            {mapped.summary.length > 0 ? (
                <div
                    role="alert"
                    className="border-destructive/40 bg-destructive/10 text-destructive rounded-lg border p-3 text-sm"
                >
                    <p className="font-medium">
                        Periksa waktu item rundown berikut:
                    </p>
                    <ul className="mt-1 list-inside list-disc">
                        {mapped.summary.map((line) => (
                            <li key={line}>{line}</li>
                        ))}
                    </ul>
                </div>
            ) : null}
            {localError ? (
                <p
                    role="alert"
                    className="border-destructive/40 bg-destructive/10 text-destructive rounded-lg border p-3 text-sm"
                >
                    {localError}
                </p>
            ) : null}
            <div className="border-border flex flex-col justify-start gap-3 border-t pt-4 sm:flex-row">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCancel}
                    disabled={pending}
                >
                    Batal
                </Button>
                <Button type="submit" disabled={pending || !dirty}>
                    {pending ? (
                        <Loader2
                            className="size-4 animate-spin"
                            aria-hidden="true"
                        />
                    ) : null}
                    Simpan Jadwal Baru
                </Button>
            </div>
        </form>
    );
}
