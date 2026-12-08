import { useCallback, useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import {
    buildEventVisit,
    classifyErrorPayload,
    classifyOutcome,
    type EventCommand,
    type EventConfirmation,
    type EventFeedback,
} from '@/lib/event-commands';
import { scopedWeddingId } from '@/lib/event-scope';
import type { NavigationContext } from '@/types/navigation';

export type EventCommandPhase =
    | 'idle'
    | 'submitting'
    | 'warning'
    | 'conflict'
    | 'cycle'
    | 'invalid'
    | 'uncertain'
    | 'saved';

export type EventCommandState = {
    phase: EventCommandPhase;
    errors: Record<string, string>;
    confirmation: EventConfirmation | null;
    message: string | null;
    feedback: EventFeedback | null;
};

const INITIAL: EventCommandState = {
    phase: 'idle',
    errors: {},
    confirmation: null,
    message: null,
    feedback: null,
};

type PendingAttempt = {
    token: number;
    command: EventCommand;
    fields: Record<string, unknown>;
    wedding: string;
    cycle: string;
    version?: number;
    listReturn?: Record<string, string | number>;
};

const SAVED_MESSAGES: Record<string, string> = {
    create: 'Event berhasil dibuat.',
    update: 'Perubahan Event tersimpan.',
    schedule: 'Event berhasil terjadwal.',
    reschedule: 'Jadwal Event berhasil tersimpan.',
    cancel: 'Event dibatalkan.',
    reopen: 'Event dibuka kembali.',
    restore: 'Event berhasil dipulihkan.',
    rundown_create: 'Item rundown berhasil ditambahkan.',
    rundown_update: 'Item rundown tersimpan.',
    rundown_delete: 'Item rundown dihapus.',
};

function savedMessage(feedback: EventFeedback): string {
    if (feedback.operation === 'delete') {
        return feedback.result === 'hard_deleted'
            ? 'Event dihapus permanen.'
            : 'Event dipindahkan ke sampah (soft delete).';
    }

    return SAVED_MESSAGES[feedback.operation] ?? 'Perubahan tersimpan.';
}

function scopeOf(
    context: NavigationContext | null | undefined,
): { wedding: string; cycle: string } | null {
    const wedding = scopedWeddingId(context);
    const cycle = context?.planningCycleVersion;
    if (!wedding || typeof cycle !== 'string' || cycle === '') {
        return null;
    }

    return { wedding, cycle };
}

/**
 * Command boundary for the Event surface. Owns a single in-flight attempt,
 * the warning/fingerprint handshake, and the outcome classification shared
 * by every mutating affordance. Transport is Inertia's router with
 * `preserveState` so recoverable responses keep the editor open.
 */
export function useEventCommand(listReturn?: Record<string, string | number>) {
    const { props } = usePage<{
        navigationContext?: NavigationContext | null;
    }>();
    const context = props.navigationContext ?? null;
    const scope = scopeOf(context);
    const [state, setState] = useState<EventCommandState>(INITIAL);
    const attemptRef = useRef<PendingAttempt | null>(null);
    const inFlightRef = useRef(false);
    const tokenRef = useRef(0);

    const reset = useCallback(() => {
        attemptRef.current = null;
        inFlightRef.current = false;
        setState(INITIAL);
    }, []);

    // Scope or cycle changed underneath an open attempt (e.g. stale-cycle
    // 303 redirect landed the user on the scoped index): drop the attempt
    // and invalidate any submit-ready draft immediately.
    useEffect(() => {
        const attempt = attemptRef.current;
        if (!attempt) {
            return;
        }
        if (
            attempt.wedding !== scope?.wedding ||
            attempt.cycle !== scope?.cycle
        ) {
            attemptRef.current = null;
            inFlightRef.current = false;
            setState({
                phase: 'cycle',
                errors: {},
                confirmation: null,
                message:
                    'Konteks Wedding berubah. Muat ulang data sebelum mencoba kembali.',
                feedback: null,
            });
        }
    }, [scope?.wedding, scope?.cycle]);

    const runAttempt = useCallback(
        (attempt: PendingAttempt, fingerprint?: string) => {
            let visit;
            try {
                visit = buildEventVisit(
                    attempt.command,
                    {
                        wedding: attempt.wedding,
                        cycle: attempt.cycle,
                        version: attempt.version,
                    },
                    attempt.fields,
                    fingerprint
                        ? { acknowledgedWarningFingerprint: fingerprint }
                        : undefined,
                );
            } catch {
                inFlightRef.current = false;
                attemptRef.current = null;
                setState({
                    phase: 'invalid',
                    errors: {
                        event: 'Permintaan tidak dapat dibangun. Periksa kembali isian Anda.',
                    },
                    confirmation: null,
                    message: null,
                    feedback: null,
                });

                return;
            }

            const isCurrent = () => attemptRef.current?.token === attempt.token;

            const query = new URLSearchParams(
                Object.entries(attempt.listReturn ?? {}).map(([key, value]) => [`return_${key}`, String(value)]),
            );
            router.visit(query.size > 0 ? `${visit.url}?${query}` : visit.url, {
                method: visit.method,
                data: visit.data as unknown as NonNullable<
                    Parameters<typeof router.visit>[1]
                >['data'],
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    if (!isCurrent()) {
                        return;
                    }
                    const outcome = classifyOutcome(page, attempt);

                    switch (outcome.kind) {
                        case 'saved':
                            attemptRef.current = null;
                            toast.success(savedMessage(outcome.feedback));
                            setState({
                                phase: 'saved',
                                errors: {},
                                confirmation: null,
                                message: null,
                                feedback: outcome.feedback,
                            });
                            break;
                        case 'warning':
                            setState({
                                phase: 'warning',
                                errors: {},
                                confirmation: outcome.confirmation,
                                message: null,
                                feedback: null,
                            });
                            break;
                        case 'invalid':
                            setState({
                                phase: 'invalid',
                                errors: outcome.errors,
                                confirmation: null,
                                message: null,
                                feedback: null,
                            });
                            break;
                        case 'conflict':
                            setState({
                                phase: 'conflict',
                                errors: {},
                                confirmation: null,
                                message: outcome.message,
                                feedback: null,
                            });
                            break;
                        case 'cycle':
                            attemptRef.current = null;
                            setState({
                                phase: 'cycle',
                                errors: {},
                                confirmation: null,
                                message:
                                    outcome.message ??
                                    'Planning cycle berubah. Muat ulang data sebelum mencoba kembali.',
                                feedback: null,
                            });
                            break;
                        case 'uncertain':
                            setState({
                                phase: 'uncertain',
                                errors: {},
                                confirmation: null,
                                message:
                                    'Hasil penyimpanan belum diketahui. Periksa data terbaru sebelum membuat permintaan baru.',
                                feedback: null,
                            });
                            break;
                    }
                },
                onError: (errors) => {
                    if (!isCurrent()) {
                        return;
                    }
                    const outcome = classifyErrorPayload(
                        errors as Record<string, string>,
                    );

                    if (outcome.kind === 'conflict') {
                        setState({
                            phase: 'conflict',
                            errors: {},
                            confirmation: null,
                            message: outcome.message,
                            feedback: null,
                        });
                    } else if (outcome.kind === 'cycle') {
                        attemptRef.current = null;
                        setState({
                            phase: 'cycle',
                            errors: {},
                            confirmation: null,
                            message:
                                'Planning cycle berubah. Muat ulang data sebelum mencoba kembali.',
                            feedback: null,
                        });
                    } else if (outcome.kind === 'invalid') {
                        setState({
                            phase: 'invalid',
                            errors: outcome.errors,
                            confirmation: null,
                            message: null,
                            feedback: null,
                        });
                    }
                },
                onHttpException: (response) => {
                    if (!isCurrent()) {
                        return true;
                    }
                    if ([401, 403, 404].includes(response.status)) {
                        setState({
                            phase: 'invalid',
                            errors: { event: 'Event tidak tersedia atau Anda tidak memiliki izin untuk tindakan ini.' },
                            confirmation: null,
                            message: null,
                            feedback: null,
                        });

                        return false;
                    }
                    setState({
                        phase: 'uncertain',
                        errors: {},
                        confirmation: null,
                        message:
                            'Permintaan tidak terkonfirmasi (terjadi kesalahan HTTP). Periksa sesi, izin, dan data terbaru.',
                        feedback: null,
                    });

                    return false;
                },
                onNetworkError: () => {
                    if (!isCurrent()) {
                        return true;
                    }
                    setState({
                        phase: 'uncertain',
                        errors: {},
                        confirmation: null,
                        message:
                            'Hasil penyimpanan belum diketahui (gangguan jaringan). Periksa data terbaru; jangan kirim ulang otomatis.',
                        feedback: null,
                    });

                    return false;
                },
                onFinish: () => {
                    if (isCurrent() || attemptRef.current === null) {
                        inFlightRef.current = false;
                    }
                },
            });
        },
        [],
    );

    const submit = useCallback(
        (
            command: EventCommand,
            fields: Record<string, unknown>,
            version?: number,
            draftCycle?: string,
        ) => {
            if (inFlightRef.current) {
                return;
            }
            if (!scope || (draftCycle !== undefined && draftCycle !== scope.cycle)) {
                setState({
                    phase: 'cycle',
                    errors: {},
                    confirmation: null,
                    message:
                        'Konteks Wedding tidak tersedia atau sudah berubah. Muat ulang halaman.',
                    feedback: null,
                });

                return;
            }
            const attempt: PendingAttempt = {
                token: ++tokenRef.current,
                command,
                fields: { ...fields },
                wedding: scope.wedding,
                cycle: scope.cycle,
                version,
                listReturn,
            };
            attemptRef.current = attempt;
            inFlightRef.current = true;
            setState({
                phase: 'submitting',
                errors: {},
                confirmation: null,
                message: null,
                feedback: null,
            });
            runAttempt(attempt);
        },
        [scope, runAttempt, listReturn],
    );

    const confirmWarning = useCallback(() => {
        const attempt = attemptRef.current;
        const fingerprint = state.confirmation?.fingerprint;
        if (
            !attempt ||
            state.phase !== 'warning' ||
            !fingerprint ||
            inFlightRef.current
        ) {
            return;
        }
        inFlightRef.current = true;
        setState((current) => ({ ...current, phase: 'submitting' }));
        runAttempt(attempt, fingerprint);
    }, [state.confirmation, state.phase, runAttempt]);

    const dismiss = useCallback(() => {
        reset();
    }, [reset]);

    const reviewLatest = useCallback(
        (url: string) => {
            reset();
            router.visit(url, { method: 'get', preserveScroll: true });
        },
        [reset],
    );

    return {
        state,
        scope,
        submit,
        confirmWarning,
        dismiss,
        reviewLatest,
        pending: state.phase === 'submitting',
    };
}
