import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import AppointmentForm from '@/components/project/appointment/appointment-form';
import {
    index,
    show,
    destroy,
} from '@/actions/App/Http/Controllers/AppointmentController';
import {
    show as groupShow,
    destroy as groupDestroy,
} from '@/actions/App/Http/Controllers/RecurrenceGroupController';
import {
    appointmentQuery,
    appointmentMutation,
    beginAppointmentMutation,
    finishAppointmentMutation,
    reviewAppointmentMutation,
} from '@/lib/appointment';
import { resourceId } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';
import type {
    AppointmentCard,
    AppointmentManagementProps,
    AppointmentOccurrenceDetail,
    AppointmentGroupDetail,
} from '@/types/project/appointment';

export function useAppointmentManagement(props: AppointmentManagementProps) {
    const { open } = useDrawerForm();
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [uncertain, setUncertain] = useState(false);
    const [reviewed, setReviewed] = useState(false);
    const mutationPending = useRef(false);
    const generation = useRef(0);
    const readCancel = useRef<{ cancel: () => void } | null>(null);
    const scope = useRef(props.weddingId);
    scope.current = props.weddingId;
    const expectedCycle = usePlanningCycleVersion();
    const query = appointmentQuery(props.filters);
    const wedding = resourceId(props.weddingId);
    const notify = () =>
        window.dispatchEvent(new Event('appointment-mutation-change'));
    const reviewKey = `appointment:reviewed:${wedding}`;
    useEffect(() => {
        const sync = () => {
            const marker = appointmentMutation(window.sessionStorage, wedding);
            setUncertain(marker !== null);
            setReviewed(
                marker !== null &&
                    window.sessionStorage.getItem(reviewKey) === marker.token,
            );
        };
        sync();
        window.addEventListener('appointment-mutation-change', sync);
        window.addEventListener('focus', sync);
        return () => {
            window.removeEventListener('appointment-mutation-change', sync);
            window.removeEventListener('focus', sync);
        };
    }, [wedding, reviewKey]);
    const startMutation = (kind: string, id: string | null) => {
        const token = beginAppointmentMutation(
            window.sessionStorage,
            wedding,
            kind,
            id,
            window.crypto.randomUUID(),
        );
        if (token !== null) window.sessionStorage.removeItem(reviewKey);
        notify();
        return token;
    };
    const settleMutation = (
        token: string | null,
        outcome: 'confirmed' | 'rejected' | 'unknown',
    ) => {
        finishAppointmentMutation(
            window.sessionStorage,
            wedding,
            token,
            outcome,
        );
        notify();
    };
    const openForm = (
        appointment: AppointmentOccurrenceDetail | null,
        data = props,
    ) => {
        if (
            scope.current !== wedding ||
            appointmentMutation(window.sessionStorage, wedding) !== null
        ) {
            setUncertain(true);
            return;
        }
        open({
            guarded: true,
            scopeKey: wedding,
            title: appointment?.title ?? 'Create New Appointment',
            description: appointment
                ? 'Silahkan isi dan ubah data dibawah ini untuk mengubah data Appointment'
                : 'Silahkan lengkapi data dibawah untuk membuat appointment baru',
            render: (controls) => (
                <AppointmentForm
                    key={controls.token}
                    controls={controls}
                    appointment={appointment}
                    management={data}
                    startMutation={startMutation}
                    settleMutation={settleMutation}
                />
            ),
        });
    };
    const visit = (url: string, edit = false, replace = false) => {
        const token = ++generation.current;
        setError('');
        router.get(
            url,
            {},
            {
                preserveScroll: true,
                replace,
                onCancelToken: (token) => {
                    readCancel.current = token;
                },
                onStart: () => setLoading(true),
                onSuccess: (page) => {
                    if (
                        token !== generation.current ||
                        page.props.weddingId !== wedding ||
                        scope.current !== wedding ||
                        window.location.pathname !==
                            new URL(url, window.location.origin).pathname
                    )
                        return;
                    if (edit && page.props.appointment)
                        openForm(
                            page.props
                                .appointment as AppointmentOccurrenceDetail,
                            page.props as unknown as AppointmentManagementProps,
                        );
                },
                onError: () => {
                    if (token === generation.current)
                        setError(
                            'Appointment gagal dimuat. Silakan coba lagi.',
                        );
                },
                onHttpException: () => {
                    if (token === generation.current)
                        setError(
                            'Appointment gagal dimuat. Silakan coba lagi.',
                        );
                    return false;
                },
                onNetworkError: () => {
                    if (token === generation.current)
                        setError(
                            'Appointment gagal dimuat. Silakan coba lagi.',
                        );
                    return false;
                },
                onFinish: () => {
                    if (token === generation.current) setLoading(false);
                },
            },
        );
    };
    const change = (patch: Record<string, unknown>, replace = false) => {
        const next = { ...props.filters, ...patch };
        if (!('page' in patch)) next.page = 1;
        if ('classification' in patch) next.status = 'all';
        else if (patch.status === 'all') next.classification = 'active';
        visit(
            withStringRouteIds(index.url)({ wedding }, { query: appointmentQuery(next) }),
            false,
            replace,
        );
    };
    const remove = (
        card:
            | AppointmentCard
            | AppointmentGroupDetail
            | AppointmentOccurrenceDetail,
    ) => {
        const recurring =
            'occurrences' in card ||
            ('representative' in card && card.kind === 'recurring');
        if (
            !('representative' in card) &&
            !('occurrences' in card) &&
            !card.permissions.delete_individual
        )
            return;
        const targetId =
            'representative' in card
                ? recurring
                    ? card.group_id
                    : card.representative.id
                : card.id;
        const title =
            'representative' in card
                ? card.representative.title
                : 'title' in card
                  ? card.title
                  : '';
        const count = 'surviving_count' in card ? card.surviving_count : 1;
        if (
            !card.permissions.delete ||
            loading ||
            mutationPending.current ||
            appointmentMutation(window.sessionStorage, wedding) !== null
        )
            return;
        if (
            !window.confirm(
                recurring
                    ? `Hapus seluruh recurrence group beserta semua appointment yang masih ada? Saat ini ${count} occurrence.`
                    : `Hapus appointment “${title}”?`,
            )
        )
            return;
        const route = recurring
            ? withStringRouteIds(groupDestroy)(
                  { wedding, recurrenceGroup: resourceId(targetId) },
                  { query },
              )
            : withStringRouteIds(destroy)(
                  {
                      wedding,
                      appointment: resourceId(targetId),
                  },
                  { query },
              );
        const mutation = startMutation('delete', targetId);
        if (mutation === null) return;
        mutationPending.current = true;
        setLoading(true);
        let confirmed = false;
        let rejected = false;
        router.delete(route.url, {
            preserveScroll: true,
            data: { expected_cycle: expectedCycle },
            onSuccess: (page) => {
                confirmed =
                    page.props.weddingId === wedding &&
                    'appointments' in page.props;
            },
            onError: () => {
                rejected = true;
                settleMutation(mutation, 'rejected');
                setError(
                    'Penghapusan ditolak. Muat ulang data dan periksa izin Anda.',
                );
            },
            onFinish: () => {
                mutationPending.current = false;
                settleMutation(
                    mutation,
                    confirmed ? 'confirmed' : rejected ? 'rejected' : 'unknown',
                );
                setLoading(false);
                if (!confirmed && !rejected)
                    setError(
                        'Penghapusan belum terkonfirmasi. Muat ulang daftar sebelum mencoba kembali.',
                    );
            },
        });
    };
    return {
        loading,
        error,
        uncertain,
        reviewed,
        reconcile: () => {
            const marker = appointmentMutation(window.sessionStorage, wedding);
            if (!marker || mutationPending.current) return;
            router.get(
                withStringRouteIds(index.url)({ wedding }, { query }),
                {},
                {
                    preserveScroll: true,
                    onSuccess: (page) => {
                        if (
                            page.props.weddingId === wedding &&
                            'appointments' in page.props &&
                            appointmentMutation(window.sessionStorage, wedding)
                                ?.token === marker.token
                        ) {
                            window.sessionStorage.setItem(
                                reviewKey,
                                marker.token,
                            );
                            notify();
                        }
                    },
                },
            );
        },
        acknowledge: () => {
            const marker = appointmentMutation(window.sessionStorage, wedding);
            if (
                marker &&
                window.sessionStorage.getItem(reviewKey) === marker.token &&
                window.confirm(
                    'Saya sudah memeriksa hasil permintaan pada data terbaru. Izinkan permintaan baru?',
                )
            ) {
                reviewAppointmentMutation(window.sessionStorage, wedding, true);
                window.sessionStorage.removeItem(reviewKey);
                notify();
            }
        },
        change,
        create: () => {
            generation.current++;
            readCancel.current?.cancel();
            readCancel.current = null;
            setLoading(false);
            openForm(null);
        },
        remove,
        edit: (id: string) =>
            visit(
                withStringRouteIds(show.url)({ wedding, appointment: resourceId(id) }, { query }),
                true,
            ),
        expand: (id: string | null) =>
            visit(
                id === null
                    ? withStringRouteIds(index.url)({ wedding }, { query })
                    : withStringRouteIds(groupShow.url)(
                          { wedding, recurrenceGroup: resourceId(id) },
                          { query },
                      ),
            ),
    };
}
