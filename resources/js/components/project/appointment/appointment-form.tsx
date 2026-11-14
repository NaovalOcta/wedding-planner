import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

import { Input } from '@/components/ui/input';

import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

import type { DrawerControls } from '@/hooks/use-drawer-form';

import type {
    AppointmentDraft,
    AppointmentReminder,
    AppointmentRecurrenceUnit,
    AppointmentManagementProps,
    AppointmentOccurrenceDetail,
} from '@/types/project/appointment';

import {
    appointmentDraft,
    appointmentErrorFocusSelector,
    appointmentPayload,
    appointmentPreview,
    appointmentQuery,
    appointmentReturnFocusSelector,
    canonicalAppointmentReminders,
} from '@/lib/appointment';

import { resourceId } from '@/lib/budget';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

import {
    store,
    update,
    cancel,
} from '@/actions/App/Http/Controllers/AppointmentController';

type Props = {
    controls: DrawerControls;
    appointment: AppointmentOccurrenceDetail | null;
    management: AppointmentManagementProps;
    startMutation: (kind: string, id: string | null) => string | null;
    settleMutation: (
        token: string | null,
        outcome: 'confirmed' | 'rejected' | 'unknown',
    ) => void;
};

export default function AppointmentForm({
    controls,
    appointment,
    management,
    startMutation,
    settleMutation,
}: Props) {
    const [original] = useState(() => appointmentDraft(appointment));

    const [draft, setDraft] = useState(original);

    const [pending, setPending] = useState(false);

    const [unknown, setUnknown] = useState(false);

    const [errors, setErrors] = useState<Record<string, string>>({});

    const [now, setNow] = useState(() => new Date());

    const [vendorSearch, setVendorSearch] = useState('');

    const [vendors, setVendors] = useState(management.vendorSelector);

    const [vendorLoading, setVendorLoading] = useState(false);

    const [vendorError, setVendorError] = useState('');

    const state = useRef({ pending: false, dirty: false });

    const vendorGeneration = useRef(0);

    const mounted = useRef(true);

    const focusErrors = useRef(false);

    const dirty = JSON.stringify(draft) !== JSON.stringify(original);

    state.current = { pending, dirty };

    const current = () => mounted.current && controls.isCurrent();

    const set = <K extends keyof AppointmentDraft>(
        key: K,
        value: AppointmentDraft[K],
    ) => setDraft((old) => ({ ...old, [key]: value }));

    const wedding = resourceId(management.weddingId);

    const expectedCycle = usePlanningCycleVersion();
    const query = appointmentQuery(management.filters);

    useEffect(() => {
        mounted.current = true;

        const unprotect = controls.protect(() =>
            state.current.pending
                ? 'pending'
                : state.current.dirty
                  ? 'dirty'
                  : 'clean',
        );

        const before = router.on('before', (event) => {
            if (
                !controls.isCurrent() ||
                event.detail.visit.method !== 'get' ||
                event.detail.visit.only?.includes('vendorSelector')
            )
                return;

            controls.close();

            if (controls.isCurrent()) event.preventDefault();
        });

        const network = router.on('networkError', (event) => {
            if (!controls.isCurrent() || !state.current.pending) return;

            event.preventDefault();

            setUnknown(true);

            focusErrors.current = true;

            setErrors({
                appointment:
                    'Hasil penyimpanan belum diketahui. Periksa data terbaru sebelum membuat permintaan baru.',
            });
        });

        const http = router.on('httpException', (event) => {
            if (!controls.isCurrent() || !state.current.pending) return;

            event.preventDefault();

            setUnknown(true);

            focusErrors.current = true;

            setErrors({
                appointment:
                    'Permintaan belum terkonfirmasi. Periksa sesi, izin, dan data terbaru.',
            });
        });

        return () => {
            mounted.current = false;
            vendorGeneration.current++;
            unprotect();
            before();
            network();
            http();
        };
    }, [controls]);

    useEffect(() => {
        controls.setGuard({ pending, dirty });
    }, [controls, pending, dirty]);

    useEffect(() => {
        if (!focusErrors.current) return;

        focusErrors.current = false;

        const selector = appointmentErrorFocusSelector(errors);

        if (!selector) return;

        window.requestAnimationFrame(() =>
            document.querySelector<HTMLElement>(selector)?.focus(),
        );
    }, [errors]);

    useEffect(() => {
        return () => {
            window.requestAnimationFrame(() => {
                const active = document.activeElement;

                if (
                    active !== null &&
                    active !== document.body &&
                    document.contains(active) &&
                    !active.closest('[aria-hidden="true"]')
                )
                    return;

                if (
                    document.querySelector(
                        '[role="dialog"]:not([aria-hidden="true"])',
                    )
                )
                    return;

                document
                    .querySelector<HTMLElement>(
                        appointmentReturnFocusSelector(wedding),
                    )
                    ?.focus();
            });
        };
    }, [wedding]);

    useEffect(() => {
        const tick = () => setNow(new Date());

        const timer = window.setInterval(tick, 1000);

        window.addEventListener('focus', tick);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('focus', tick);
        };
    }, []);

    const lookup = (vendor_page = 1) => {
        if (!current() || state.current.pending) return;

        const generation = ++vendorGeneration.current;

        setVendorLoading(true);

        setVendorError('');

        router.get(
            window.location.pathname,
            {
                ...query,
                vendor_q: vendorSearch,
                vendor_page,
                vendor_per_page: 15,
            },
            {
                only: ['vendorSelector'],
                preserveState: true,
                preserveScroll: true,
                replace: true,

                onSuccess: (page) => {
                    if (
                        current() &&
                        generation === vendorGeneration.current &&
                        page.props.weddingId === wedding
                    )
                        setVendors(
                            page.props
                                .vendorSelector as AppointmentManagementProps['vendorSelector'],
                        );
                },

                onError: () => {
                    if (current() && generation === vendorGeneration.current)
                        setVendorError(
                            'Wedding Vendor gagal dimuat. Coba lagi.',
                        );
                },

                onFinish: () => {
                    if (current() && generation === vendorGeneration.current)
                        setVendorLoading(false);
                },
            },
        );
    };

    const lookupRef = useRef(lookup);

    lookupRef.current = lookup;

    useEffect(() => {
        const timer = window.setTimeout(() => lookupRef.current(), 300);

        return () => window.clearTimeout(timer);
    }, [vendorSearch]);

    const mutate = (cancellation: boolean) => {
        if (!current() || state.current.pending || unknown) return;

        if (
            appointment &&
            !appointment.permissions[cancellation ? 'cancel' : 'update']
        )
            return;

        if (!appointment && !management.permissions.create) return;

        if (
            cancellation &&
            (!window.confirm(
                'Cancel Appointment ini? Hanya occurrence ini yang dibatalkan.',
            ) ||
                (dirty &&
                    !window.confirm(
                        'Buang perubahan yang belum disimpan dan batalkan occurrence ini?',
                    )))
        )
            return;

        let body: Record<string, string | number | boolean | null> = {
            expected_cycle: expectedCycle,
        };

        if (!cancellation) {
            try {
                body = {
                    expected_cycle: expectedCycle,
                    ...appointmentPayload(draft, appointment ? original : null),
                };
            } catch (error) {
                const message =
                    error instanceof Error
                        ? error.message
                        : 'Data tidak valid.';

                const [field, ...detail] = message.split(':');

                focusErrors.current = true;

                setErrors({
                    [detail.length ? field : 'appointment']: detail.length
                        ? detail.join(':').trim()
                        : message,
                });

                return;
            }

            if (appointment && !cancellation && Object.keys(body).length === 1) return;
        }

        const route = appointment
            ? cancellation
                ? withStringRouteIds(cancel)(
                      { wedding, appointment: resourceId(appointment.id) },
                      { query },
                  )
                : withStringRouteIds(update.patch)(
                      { wedding, appointment: resourceId(appointment.id) },
                      { query },
                  )
            : withStringRouteIds(store)({ wedding }, { query });

        const mutation = startMutation(
            cancellation ? 'cancel' : appointment ? 'update' : 'create',
            appointment?.id ?? null,
        );
        if (mutation === null) {
            setUnknown(true);
            focusErrors.current = true;
            setErrors({
                appointment:
                    'Periksa hasil permintaan sebelumnya pada daftar terbaru.',
            });
            return;
        }
        state.current.pending = true;

        controls.setGuard({ dirty, pending: true });

        setPending(true);

        setErrors({});

        let settled = false;

        router.visit(route.url, {
            method: route.method,
            data: body,
            preserveScroll: true,

            onError: (next) => {
                settled = true;
                settleMutation(mutation, 'rejected');
                if (current()) {
                    focusErrors.current = true;
                    setErrors(next);
                }
            },

            onSuccess: (page) => {
                const data =
                    page.props as unknown as AppointmentManagementProps;

                settled =
                    data.weddingId === wedding &&
                    Boolean(data.appointment || data.group);
                if (settled) settleMutation(mutation, 'confirmed');

                if (current() && settled) controls.complete();
            },

            onFinish: () => {
                if (!settled) settleMutation(mutation, 'unknown');
                if (!current()) return;

                state.current.pending = false;

                setPending(false);

                if (!settled) {
                    setUnknown(true);

                    focusErrors.current = true;

                    setErrors({
                        appointment:
                            'Hasil permintaan belum diketahui. Tutup form dan periksa daftar terbaru sebelum mencoba lagi.',
                    });
                }
            },
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        mutate(false);
    };

    const error = (name: string) =>
        errors[name] ? (
            <p
                role="alert"
                tabIndex={-1}
                data-appointment-error={name}
                className="text-destructive mt-1 text-xs"
            >
                {errors[name]}
            </p>
        ) : null;

    const preview = appointmentPreview(draft, now);

    const reminders = canonicalAppointmentReminders.filter(
        (preset) =>
            preset === 'none' ||
            (draft.includeTime
                ? preset !== 'on_day_0900'
                : [
                      'on_day_0900',
                      'day_before_0900',
                      'two_days_before_0900',
                      'week_before_0900',
                  ].includes(preset)),
    );

    const group = management.recurrenceGroupSummary;

    return (
        <form
            className="h-[calc(100vh-200px)] space-y-4 overflow-y-auto p-4"
            onSubmit={submit}
        >
            <fieldset disabled={pending || unknown} className="space-y-4">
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
                        value={draft.title}
                        onChange={(event) => set('title', event.target.value)}
                        required
                        maxLength={255}
                        placeholder="Masukkan judul"
                    />
                    {error('title')}
                </div>
                <div>
                    <label
                        htmlFor="description"
                        className="mb-1 block text-sm font-medium"
                    >
                        Description
                    </label>
                    <Input
                        id="description"
                        name="description"
                        value={draft.description}
                        onChange={(event) =>
                            set('description', event.target.value)
                        }
                        placeholder="Masukkan deskripsi"
                    />
                    {error('description')}
                </div>
                <div>
                    <label
                        htmlFor="appointment_date"
                        className="mb-1 block text-sm font-medium"
                    >
                        Start Date <span className="text-red-500">*</span>
                    </label>
                    <Input
                        id="appointment_date"
                        name="appointment_date"
                        type="date"
                        min="1000-01-01"
                        max="9999-12-31"
                        value={draft.appointment_date}
                        onChange={(event) =>
                            set('appointment_date', event.target.value)
                        }
                        required
                        className="cursor-pointer"
                    />
                    {error('appointment_date')}
                    <div className="my-2 flex flex-wrap items-center gap-5">
                        <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                            <Input
                                type="checkbox"
                                checked={draft.includeTime}
                                onChange={(event) =>
                                    set('includeTime', event.target.checked)
                                }
                                className="text-primary focus:ring-primary size-3.5 cursor-pointer rounded border-gray-300"
                            />
                            Include Time
                        </label>
                        {!appointment && (
                            <label className="flex cursor-pointer items-center gap-2 text-sm font-medium">
                                <Input
                                    type="checkbox"
                                    checked={draft.recurrence_enabled}
                                    onChange={(event) =>
                                        set(
                                            'recurrence_enabled',
                                            event.target.checked,
                                        )
                                    }
                                    className="text-primary focus:ring-primary size-3.5 cursor-pointer rounded border-gray-300"
                                />
                                Repeat Appointment
                            </label>
                        )}
                    </div>
                </div>
                {draft.includeTime && (
                    <div>
                        <label
                            htmlFor="start_time"
                            className="mb-1 block text-sm font-medium"
                        >
                            Start Time
                        </label>
                        <Input
                            id="start_time"
                            name="start_time"
                            type="time"
                            step="1"
                            value={draft.start_time}
                            onChange={(event) =>
                                set('start_time', event.target.value)
                            }
                            required
                            className="cursor-pointer"
                        />
                        {error('start_time')}
                    </div>
                )}
                {!appointment && draft.recurrence_enabled && (
                    <div className="bg-muted mt-3 space-y-3 rounded-lg border p-3.5">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label
                                    htmlFor="recurrence_interval"
                                    className="text-muted-foreground mb-1 block text-xs font-medium"
                                >
                                    Ulangi Setiap
                                </label>
                                <Input
                                    id="recurrence_interval"
                                    type="number"
                                    min={1}
                                    max={30}
                                    value={draft.recurrence_interval}
                                    onChange={(event) =>
                                        set(
                                            'recurrence_interval',
                                            Number(event.target.value),
                                        )
                                    }
                                />
                                {error('recurrence_interval')}
                            </div>
                            <div>
                                <label className="text-muted-foreground mb-1 block text-xs font-medium">
                                    Satuan Waktu
                                </label>
                                <Select
                                    value={draft.recurrence_unit}
                                    onValueChange={(value) =>
                                        set(
                                            'recurrence_unit',
                                            value as AppointmentRecurrenceUnit,
                                        )
                                    }
                                >
                                    <SelectTrigger className="h-12 w-full cursor-pointer bg-white capitalize">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {(
                                            ['day', 'week', 'month'] as const
                                        ).map((unit) => (
                                            <SelectItem key={unit} value={unit}>
                                                {unit}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {error('recurrence_unit')}
                            </div>
                        </div>
                        <div>
                            <label
                                htmlFor="recurrence_count"
                                className="text-muted-foreground mb-1 block text-xs font-medium"
                            >
                                Jumlah Pengulangan (termasuk tanggal awal)
                            </label>
                            <Input
                                id="recurrence_count"
                                type="number"
                                min={2}
                                max={30}
                                value={draft.recurrence_count}
                                onChange={(event) =>
                                    set(
                                        'recurrence_count',
                                        Number(event.target.value),
                                    )
                                }
                            />
                            {error('recurrence_count')}
                        </div>
                    </div>
                )}
                {appointment && (
                    <p className="bg-muted text-muted-foreground rounded-lg border p-3.5 text-xs">
                        {group
                            ? `Recurrence tetap: anchor ${group.anchor_date}, setiap ${group.recurrence_interval} ${group.recurrence_unit}; ${group.surviving_count} tersisa dari ${group.requested_count}. Edit hanya occurrence ini.`
                            : 'Appointment tunggal; recurrence tidak dapat diubah.'}
                    </p>
                )}
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Reminder
                    </label>
                    <Select
                        value={draft.reminder_preset}
                        onValueChange={(value) =>
                            set('reminder_preset', value as AppointmentReminder)
                        }
                    >
                        <SelectTrigger className="hover:border-accent w-full cursor-pointer capitalize">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {!reminders.includes(draft.reminder_preset) && (
                                <SelectItem value={draft.reminder_preset}>
                                    {draft.reminder_preset} (pilih pengingat
                                    yang sesuai)
                                </SelectItem>
                            )}
                            {reminders.map((value) => (
                                <SelectItem key={value} value={value}>
                                    {value.replaceAll('_', ' ')}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {error('reminder_preset')}
                    {!reminders.includes(draft.reminder_preset) && (
                        <p role="alert" className="text-destructive text-xs">
                            Pilih pengingat yang sesuai dengan mode waktu.
                        </p>
                    )}
                    <div
                        className="text-muted-foreground mt-2 space-y-1 text-xs"
                        aria-live="polite"
                    >
                        <p>
                            Perkiraan pengingat (Asia/Jakarta); hasil server
                            setelah simpan menjadi acuan.
                        </p>
                        {preview
                            .filter((item) => item.due_at !== null)
                            .map((item) => (
                                <p key={item.sequence}>
                                    {item.sequence}. {item.appointment_date}:{' '}
                                    {item.due_at?.replace('T', ' ')}
                                    {item.expired
                                        ? ' — waktu pengingat sudah lewat'
                                        : !item.eligible
                                          ? ' — tidak aktif'
                                          : ''}
                                </p>
                            ))}
                    </div>
                </div>
                <div>
                    <label
                        htmlFor="duration"
                        className="mb-1 block text-sm font-medium"
                    >
                        Duration (minutes)
                    </label>
                    <Input
                        id="duration"
                        name="duration"
                        type="number"
                        min={1}
                        max={1440}
                        disabled={!draft.includeTime}
                        value={draft.duration}
                        onChange={(event) =>
                            set('duration', event.target.value)
                        }
                        placeholder="Masukkan durasi appointment"
                    />
                    {error('duration')}
                </div>
                <div>
                    <label className="mb-1 block text-sm font-medium">
                        Status
                    </label>
                    <Input
                        readOnly
                        value={
                            appointment?.effective_status ??
                            'Ditentukan server dari jadwal'
                        }
                    />
                </div>
                <div>
                    <label
                        htmlFor="location"
                        className="mb-1 block text-sm font-medium"
                    >
                        Location <span className="text-red-500">*</span>
                    </label>
                    <Input
                        id="location"
                        name="location"
                        required
                        maxLength={255}
                        value={draft.location}
                        onChange={(event) =>
                            set('location', event.target.value)
                        }
                        placeholder="Masukkan lokasi"
                    />
                    {error('location')}
                </div>
                <div>
                    <label
                        htmlFor="wedding_vendor_id"
                        className="mb-1 block text-sm font-medium"
                    >
                        Wedding Vendor (opsional)
                    </label>
                    <Input
                        aria-label="Cari Wedding Vendor"
                        value={vendorSearch}
                        onChange={(event) =>
                            setVendorSearch(event.target.value)
                        }
                        placeholder="Cari Wedding Vendor"
                    />
                    <select
                        id="wedding_vendor_id"
                        className="border-input bg-card mt-2 w-full rounded-md border p-2 text-sm"
                        value={draft.wedding_vendor_id ?? ''}
                        onChange={(event) =>
                            set(
                                'wedding_vendor_id',
                                event.target.value === ''
                                    ? null
                                    : resourceId(event.target.value),
                            )
                        }
                    >
                        <option value="">Tanpa Wedding Vendor</option>
                        {draft.wedding_vendor_id &&
                            !vendors?.data.some(
                                (vendor) =>
                                    vendor.id === draft.wedding_vendor_id,
                            ) && (
                                <option value={draft.wedding_vendor_id}>
                                    {appointment?.vendor?.id ===
                                    draft.wedding_vendor_id
                                        ? appointment.vendor.vendor_name
                                        : 'Wedding Vendor terpilih'}
                                </option>
                            )}
                        {vendors?.data.map((vendor) => (
                            <option key={vendor.id} value={vendor.id}>
                                {vendor.vendor_name}
                            </option>
                        ))}
                    </select>
                    {error('wedding_vendor_id')}
                    {vendorLoading && (
                        <p
                            role="status"
                            className="text-muted-foreground text-xs"
                        >
                            Memuat Wedding Vendor…
                        </p>
                    )}
                    {vendorError && <p role="alert">{vendorError}</p>}
                    <div className="mt-2 flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={
                                vendorLoading ||
                                !vendors ||
                                vendors.meta.current_page <= 1
                            }
                            onClick={() =>
                                lookup((vendors?.meta.current_page ?? 1) - 1)
                            }
                        >
                            Sebelumnya
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={
                                vendorLoading ||
                                !vendors ||
                                vendors.meta.current_page >=
                                    vendors.meta.last_page
                            }
                            onClick={() =>
                                lookup((vendors?.meta.current_page ?? 1) + 1)
                            }
                        >
                            Berikutnya
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => lookup()}
                        >
                            Muat ulang Vendor
                        </Button>
                    </div>
                </div>
            </fieldset>
            {error('appointment')}
            <div className="border-border flex flex-wrap justify-end gap-2 border-t pt-4">
                {appointment?.permissions.cancel &&
                    appointment.effective_status !== 'cancelled' && (
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={pending || unknown}
                            onClick={() => mutate(true)}
                        >
                            Cancel Appointment
                        </Button>
                    )}
                <Button
                    type="button"
                    variant="outline"
                    disabled={pending}
                    onClick={controls.close}
                >
                    Tutup
                </Button>
                <Button
                    type="submit"
                    disabled={
                        pending ||
                        unknown ||
                        (appointment
                            ? !appointment.permissions.update || !dirty
                            : !management.permissions.create)
                    }
                >
                    {pending ? 'Menyimpan…' : 'Submit'}
                </Button>
            </div>
        </form>
    );
}
