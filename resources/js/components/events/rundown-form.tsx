import { useEffect, useState, type FormEvent } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TextArea } from '@/components/ui/input-text-area';
import { fromWibInput, toWibInput } from '@/lib/event-datetime';
import type { RundownWire } from '@/types/events';

export type RundownFormDraft = {
    activity_name: string;
    description: string;
    start_at: string;
    end_at: string;
};

export const EMPTY_RUNDOWN_DRAFT: RundownFormDraft = {
    activity_name: '',
    description: '',
    start_at: '',
    end_at: '',
};

/** Local pair/format validation only; parent bounds stay server-authoritative. */
export function validateRundownDraft(
    draft: RundownFormDraft,
): Record<string, string> {
    const errors: Record<string, string> = {};

    if (draft.activity_name.trim() === '') {
        errors.activity_name = 'Nama aktivitas wajib diisi.';
    } else if (draft.activity_name.trim().length > 255) {
        errors.activity_name = 'Nama aktivitas maksimal 255 karakter.';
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

    return errors;
}

type RundownFormProps = {
    mode: 'create' | 'update';
    initial?: RundownWire;
    pending: boolean;
    errors: Record<string, string>;
    onSubmit: (fields: Record<string, unknown>) => void;
    onCancel: () => void;
    onDirtyChange?: (dirty: boolean) => void;
};

function toDraft(initial?: RundownWire): RundownFormDraft {
    return {
        activity_name: initial?.activity_name ?? '',
        description: initial?.description ?? '',
        start_at: toWibInput(initial?.start_at ?? null),
        end_at: toWibInput(initial?.end_at ?? null),
    };
}

export default function RundownForm({
    mode,
    initial,
    pending,
    errors,
    onSubmit,
    onCancel,
    onDirtyChange,
}: RundownFormProps) {
    // Draft baseline is captured at mount; parents remount via `key` for a fresh snapshot.
    const [base] = useState<RundownFormDraft>(() => toDraft(initial));
    const [draft, setDraft] = useState<RundownFormDraft>(base);
    const [localErrors, setLocalErrors] = useState<Record<string, string>>({});

    const mergedErrors = { ...localErrors, ...errors };
    const dirty = JSON.stringify(draft) !== JSON.stringify(base);

    useEffect(() => {
        onDirtyChange?.(dirty);
    }, [dirty, onDirtyChange]);

    const set = <K extends keyof RundownFormDraft>(
        key: K,
        value: RundownFormDraft[K],
    ) => {
        setDraft((current) => ({ ...current, [key]: value }));
        setLocalErrors((current) => ({ ...current, [key]: '' }));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (pending) {
            return;
        }
        const validation = validateRundownDraft(draft);
        setLocalErrors(validation);
        if (Object.keys(validation).length > 0) {
            return;
        }
        const start = fromWibInput(draft.start_at);
        const end = fromWibInput(draft.end_at);
        const startValue = start.ok ? start.value : null;
        const endValue = end.ok ? end.value : null;

        if (mode === 'create') {
            const fields: Record<string, unknown> = {
                activity_name: draft.activity_name.trim(),
            };
            if (draft.description.trim() !== '') {
                fields.description = draft.description.trim();
            }
            if (startValue !== null) {
                fields.start_at = startValue;
                fields.end_at = endValue;
            }

            onSubmit(fields);

            return;
        }
        const fields: Record<string, unknown> = {};
        const baseStart = base.start_at === '' ? null : base.start_at;
        const baseEnd = base.end_at === '' ? null : base.end_at;

        if (draft.activity_name.trim() !== base.activity_name.trim()) {
            fields.activity_name = draft.activity_name.trim();
        }
        if (draft.description.trim() !== base.description.trim()) {
            fields.description =
                draft.description.trim() === ''
                    ? null
                    : draft.description.trim();
        }
        if (startValue !== baseStart) {
            fields.start_at = startValue;
        }
        if (endValue !== baseEnd) {
            fields.end_at = endValue;
        }

        onSubmit(fields);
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

    const inputProps = (name: 'activity_name' | 'start_at' | 'end_at') => ({
        'aria-invalid': mergedErrors[name] ? true : undefined,
        'aria-describedby': mergedErrors[name] ? `${name}-error` : undefined,
    });

    return (
        <form className="space-y-4" onSubmit={submit} noValidate>
            <div>
                <label
                    htmlFor="activity_name"
                    className="mb-1 block text-sm font-medium"
                >
                    Activity <span className="text-red-500">*</span>
                </label>
                <Input
                    id="activity_name"
                    name="activity_name"
                    type="text"
                    value={draft.activity_name}
                    onChange={(event) =>
                        set('activity_name', event.target.value)
                    }
                    placeholder="Masukkan nama aktivitas"
                    required
                    {...inputProps('activity_name')}
                />
                {fieldError('activity_name')}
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
            <div className="border-border flex flex-col justify-start gap-3 border-t pt-4 sm:flex-row">
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCancel}
                    disabled={pending}
                >
                    Batal
                </Button>
                <Button type="submit" disabled={pending}>
                    {pending ? (
                        <Loader2
                            className="size-4 animate-spin"
                            aria-hidden="true"
                        />
                    ) : null}
                    Simpan Item
                </Button>
            </div>
        </form>
    );
}
