import { useEffect, useState, type FormEvent } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TextArea } from '@/components/ui/input-text-area';
import { fromWibInput, toWibInput } from '@/lib/event-datetime';

export type EventFormDraft = {
    title: string;
    description: string;
    location: string;
    start_at: string;
    end_at: string;
};

export type EventFormMode = 'create' | 'update' | 'schedule';

export type EventValidationContext =
    | 'create-draft'
    | 'create-schedule'
    | 'update'
    | 'schedule';

export const EMPTY_EVENT_DRAFT: EventFormDraft = {
    title: '',
    description: '',
    location: '',
    start_at: '',
    end_at: '',
};

/**
 * Local, presentational validation. The server remains authoritative; these
 * rules only block submits that would be rejected anyway, and never invent
 * values (an empty schedule stays an empty schedule).
 */
export function validateEventDraft(
    draft: EventFormDraft,
    context: EventValidationContext,
    serverNow?: string,
): Record<string, string> {
    const errors: Record<string, string> = {};
    const title = draft.title.trim();

    if (title === '') {
        errors.title = 'Judul wajib diisi.';
    } else if (title.length > 255) {
        errors.title = 'Judul maksimal 255 karakter.';
    }

    const start = draft.start_at.trim();
    const end = draft.end_at.trim();

    if ((start === '') !== (end === '')) {
        errors[start === '' ? 'start_at' : 'end_at'] =
            'Isi keduanya atau kosongkan keduanya.';
    }

    const startWib =
        start === '' ? { ok: true as const, value: null } : fromWibInput(start);
    const endWib =
        end === '' ? { ok: true as const, value: null } : fromWibInput(end);

    if (!startWib.ok) {
        errors.start_at = startWib.error;
    }
    if (!endWib.ok) {
        errors.end_at = endWib.error;
    }

    const startValue = startWib.ok ? startWib.value : null;
    const endValue = endWib.ok ? endWib.value : null;

    if (startValue && endValue && endValue <= startValue) {
        errors.end_at = 'Waktu selesai harus setelah waktu mulai.';
    }

    const scheduleLike =
        context === 'create-schedule' || context === 'schedule';
    if (scheduleLike) {
        if (draft.location.trim() === '') {
            errors.location = 'Lokasi wajib diisi untuk memjadwalkan Event.';
        }
        if (!startValue || !endValue) {
            errors.start_at =
                errors.start_at ?? 'Jadwal (mulai dan selesai) wajib diisi.';
        } else if (serverNow) {
            const nowWib = toWibInput(serverNow);
            if (nowWib !== '' && endValue <= nowWib) {
                errors.end_at = 'Waktu selesai harus berada di masa depan.';
            }
        }
    }

    if (draft.location.trim().length > 255) {
        errors.location = 'Lokasi maksimal 255 karakter.';
    }

    return errors;
}

type EventFormProps = {
    mode: EventFormMode;
    initial?: Partial<
        Record<'title' | 'description' | 'location', string | null> & {
            start_at: string | null;
            end_at: string | null;
        }
    >;
    serverNow?: string;
    pending: boolean;
    errors: Record<string, string>;
    onSubmit: (
        fields: Record<string, unknown>,
        intent?: 'draft' | 'schedule',
    ) => void;
    onCancel: () => void;
    onDirtyChange?: (dirty: boolean) => void;
};

function toDraft(initial?: EventFormProps['initial']): EventFormDraft {
    return {
        title: initial?.title ?? '',
        description: initial?.description ?? '',
        location: initial?.location ?? '',
        start_at: toWibInput(initial?.start_at ?? null),
        end_at: toWibInput(initial?.end_at ?? null),
    };
}

export default function EventForm({
    mode,
    initial,
    serverNow,
    pending,
    errors,
    onSubmit,
    onCancel,
    onDirtyChange,
}: EventFormProps) {
    const [base] = useState<EventFormDraft>(() => toDraft(initial));
    const [draft, setDraft] = useState<EventFormDraft>(base);
    const [localErrors, setLocalErrors] = useState<Record<string, string>>({});

    const mergedErrors = { ...localErrors, ...errors };
    const dirty = JSON.stringify(draft) !== JSON.stringify(base);

    useEffect(() => {
        onDirtyChange?.(dirty);
    }, [dirty, onDirtyChange]);

    const set = <K extends keyof EventFormDraft>(
        key: K,
        value: EventFormDraft[K],
    ) => {
        setDraft((current) => ({ ...current, [key]: value }));
        setLocalErrors((current) => ({ ...current, [key]: '' }));
    };

    const buildFields = (
        context: EventValidationContext,
    ): Record<string, unknown> | null => {
        const validation = validateEventDraft(draft, context, serverNow);
        setLocalErrors(validation);
        if (Object.keys(validation).length > 0) {
            return null;
        }
        const start = fromWibInput(draft.start_at);
        const end = fromWibInput(draft.end_at);
        const startValue = start.ok ? start.value : null;
        const endValue = end.ok ? end.value : null;

        if (mode === 'update') {
            const fields: Record<string, unknown> = {};
            const ns = start.ok ? start.value : null;
            const ne = end.ok ? end.value : null;
            const baseStart = base.start_at === '' ? null : base.start_at;
            const baseEnd = base.end_at === '' ? null : base.end_at;

            if (draft.title.trim() !== base.title.trim()) {
                fields.title = draft.title.trim();
            }
            if (draft.description.trim() !== base.description.trim()) {
                fields.description =
                    draft.description.trim() === ''
                        ? null
                        : draft.description.trim();
            }
            if (draft.location.trim() !== base.location.trim()) {
                fields.location =
                    draft.location.trim() === '' ? null : draft.location.trim();
            }
            if (ns !== baseStart) {
                fields.start_at = ns;
            }
            if (ne !== baseEnd) {
                fields.end_at = ne;
            }

            return fields;
        }

        const fields: Record<string, unknown> = { title: draft.title.trim() };
        if (draft.description.trim() !== '') {
            fields.description = draft.description.trim();
        }
        if (draft.location.trim() !== '') {
            fields.location = draft.location.trim();
        }
        if (startValue !== null) {
            fields.start_at = startValue;
            fields.end_at = endValue;
        }

        return fields;
    };

    const submitFor =
        (context: EventValidationContext, intent?: 'draft' | 'schedule') =>
        (event: FormEvent) => {
            event.preventDefault();
            if (pending) {
                return;
            }
            const fields = buildFields(context);
            if (fields === null) {
                return;
            }
            onSubmit(fields, intent);
        };

    const fieldError = (name: string) =>
        mergedErrors[name] ? (
            <p
                id={`${name}-error`}
                role="alert"
                className="text-destructive mt-1 text-sm"
            >
                {mergedErrors[name]}
            </p>
        ) : null;

    const inputProps = (
        name: 'title' | 'location' | 'start_at' | 'end_at',
    ) => ({
        'aria-invalid': mergedErrors[name] ? true : undefined,
        'aria-describedby': mergedErrors[name] ? `${name}-error` : undefined,
    });

    return (
        <form
            className="space-y-4"
            onSubmit={submitFor(
                mode === 'create'
                    ? 'create-draft'
                    : mode === 'update'
                      ? 'update'
                      : 'schedule',
                mode === 'create' ? 'draft' : undefined,
            )}
            noValidate
        >
            <div>
                <label
                    htmlFor="title"
                    className="mb-1 block text-sm font-medium"
                >
                    Title <span className="text-red-500">*</span>
                </label>
                <Input
                    id="title"
                    name="title"
                    type="text"
                    value={draft.title}
                    onChange={(event) => set('title', event.target.value)}
                    placeholder="Masukkan judul event"
                    required
                    {...inputProps('title')}
                />
                {fieldError('title')}
            </div>
            <div>
                <label
                    htmlFor="description"
                    className="mb-1 block text-sm font-medium"
                >
                    Description
                </label>
                <TextArea
                    id="description"
                    name="description"
                    value={draft.description}
                    onChange={(event) => set('description', event.target.value)}
                    placeholder="Masukkan deskripsi (opsional)"
                    rows={3}
                />
                {fieldError('description')}
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        htmlFor="start_at"
                        className="mb-1 block text-sm font-medium"
                    >
                        Start (WIB)
                    </label>
                    <Input
                        id="start_at"
                        name="start_at"
                        type="datetime-local"
                        step={1}
                        value={draft.start_at}
                        onChange={(event) =>
                            set('start_at', event.target.value)
                        }
                        {...inputProps('start_at')}
                    />
                    {fieldError('start_at')}
                </div>
                <div>
                    <label
                        htmlFor="end_at"
                        className="mb-1 block text-sm font-medium"
                    >
                        End (WIB)
                    </label>
                    <Input
                        id="end_at"
                        name="end_at"
                        type="datetime-local"
                        step={1}
                        value={draft.end_at}
                        onChange={(event) => set('end_at', event.target.value)}
                        {...inputProps('end_at')}
                    />
                    {fieldError('end_at')}
                </div>
            </div>
            <div>
                <label
                    htmlFor="location"
                    className="mb-1 block text-sm font-medium"
                >
                    Location
                </label>
                <Input
                    id="location"
                    name="location"
                    type="text"
                    value={draft.location}
                    onChange={(event) => set('location', event.target.value)}
                    placeholder="Masukkan lokasi event"
                    {...inputProps('location')}
                />
                {fieldError('location')}
            </div>
            <div className="border-border flex flex-col justify-start gap-3 border-t pt-4 sm:flex-row">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCancel}
                    disabled={pending}
                >
                    Batal
                </Button>
                {mode === 'create' ? (
                    <>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={pending}
                        >
                            {pending ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Simpan sebagai Draft
                        </Button>
                        <Button
                            type="button"
                            disabled={pending}
                            onClick={submitFor('create-schedule', 'schedule')}
                        >
                            {pending ? (
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            ) : null}
                            Jadwalkan Event
                        </Button>
                    </>
                ) : mode === 'update' ? (
                    <Button type="submit" disabled={pending || !dirty}>
                        {pending ? (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        ) : null}
                        Simpan Perubahan
                    </Button>
                ) : (
                    <Button type="submit" disabled={pending}>
                        {pending ? (
                            <Loader2
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                        ) : null}
                        Jadwalkan Event
                    </Button>
                )}
            </div>
        </form>
    );
}
