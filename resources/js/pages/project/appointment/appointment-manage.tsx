import { Head, usePage } from '@inertiajs/react';
import ReminderAssessments, {
    type SavedAppointmentReminder,
} from '@/components/project/appointment/reminder-assessments';

import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';

import { SearchBar } from '@/components/search-bar';

import { Select, SelectContent, SelectItem } from '@/components/ui/select';

import { SelectTrigger, SelectValue } from '@radix-ui/react-select';

import {
    ArrowUpDown,
    CalendarClock,
    CalendarDays,
    CheckCircle2,
    CircleX,
    Clock3,
    Filter,
    MapPin,
    Plus,
} from 'lucide-react';

import type { AppointmentManagementProps } from '@/types/project/appointment';

import {
    canonicalAppointmentStatuses,
    appointmentSort,
} from '@/lib/appointment';

import { displayDate } from '@/lib/budget';

import { useAppointmentManagement } from '@/hooks/use-appointment-management';

import { appointmentStatusColor } from '@/components/project/appointment/table-content';

import AppointmentTable from '@/components/project/appointment/table';

export default function ManageAppointment(props: AppointmentManagementProps) {
    const page = usePage();
    const savedReminders =
        (page.flash.appointment_reminders as
            | SavedAppointmentReminder[]
            | undefined) ??
        (
            props.group?.occurrences ??
            (props.appointment ? [props.appointment] : [])
        ).map((occurrence) => ({
            occurrence_id: occurrence.id,
            ...occurrence.reminder,
        }));
    const { appointments, statistics, nearestAppointments, filters } = props;

    const actions = useAppointmentManagement(props);

    const [search, setSearch] = useState(filters.q);

    const latest = useRef(actions);

    latest.current = actions;

    const recovery = useRef('');

    useEffect(() => {
        setSearch(filters.q);
    }, [filters.q]);

    useEffect(() => {
        if (search === filters.q) return;

        const timer = window.setTimeout(
            () => latest.current.change({ q: search }, true),
            300,
        );

        return () => window.clearTimeout(timer);
    }, [search, filters.q]);

    useEffect(() => {
        const key = JSON.stringify(filters);

        if (
            appointments.meta.current_page > appointments.meta.last_page &&
            recovery.current !== key
        ) {
            recovery.current = key;

            latest.current.change({ page: appointments.meta.last_page }, true);
        }
    }, [appointments.meta.current_page, appointments.meta.last_page, filters]);

    const sortToken =
        [
            'all',
            'title_asc',
            'title_desc',
            'date_newewst',
            'date_oldest',
            'start_date_asc',
            'start_date_desc',
            'duration_asc',
            'duration_desc',
        ].find((token) => {
            const [sort, direction] = appointmentSort(token);

            return sort === filters.sort && direction === filters.direction;
        }) ?? 'all';

    return (
        <>
            <Head title="Manage Appointment" />
            <div className="m-5 space-y-5 sm:m-10">
                <ReminderAssessments assessments={savedReminders} />
                <div className="flex flex-col items-center justify-between gap-5 text-center break-all sm:break-normal lg:flex-row lg:text-start">
                    <div>
                        <h1
                            tabIndex={-1}
                            data-appointment-return-focus={props.weddingId}
                            className="text-foreground text-3xl font-semibold"
                        >
                            Appointment Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola Appointment pernikahan dibawah ini
                        </p>
                    </div>
                </div>
                {/* Dashboard overview */}
                <section className="space-y-4">
                    {/* Total appointments */}
                    <div className="border-border bg-card w-full rounded-xl border p-5 text-center sm:text-start">
                        <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                            <span className="text-muted-foreground text-sm">
                                Total Appointment
                            </span>
                            <div className="rounded-lg bg-blue-100 p-2 text-blue-700">
                                <CalendarDays className="size-5" />
                            </div>
                        </div>
                        <p className="mt-4 text-3xl font-semibold">
                            {statistics.total}
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Seluruh occurrence tercatat
                        </p>
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {/* Upcoming appointments */}
                        <div className="border-border bg-card rounded-xl border p-5 text-center sm:text-start">
                            <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                                <span className="text-muted-foreground text-sm">
                                    Upcoming
                                </span>
                                <div className="rounded-lg bg-purple-100 p-2 text-purple-700">
                                    <CalendarClock className="size-5" />
                                </div>
                            </div>
                            <p className="mt-4 text-3xl font-semibold">
                                {statistics.upcoming}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Belum selesai dan waktunya belum lewat
                            </p>
                        </div>
                        {/* Ongoing */}
                        <div className="border-border bg-card rounded-xl border p-5 text-center sm:text-start">
                            <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                                <span className="text-muted-foreground text-sm">
                                    Ongoing
                                </span>
                                <div className="rounded-lg bg-amber-100 p-2 text-amber-700">
                                    <Clock3 className="size-5" />
                                </div>
                            </div>

                            <p className="mt-4 text-3xl font-semibold">
                                {statistics.ongoing}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Appointment sedang berlangsung
                            </p>
                        </div>
                        {/* Completed */}
                        <div className="border-border bg-card rounded-xl border p-5 text-center sm:text-start">
                            <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                                <span className="text-muted-foreground text-sm">
                                    Completed
                                </span>
                                <div className="rounded-lg bg-green-100 p-2 text-green-700">
                                    <CheckCircle2 className="size-5" />
                                </div>
                            </div>
                            <p className="mt-4 text-3xl font-semibold">
                                {statistics.completed}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Appointment yang telah selesai
                            </p>
                        </div>
                        {/* Cancelled */}
                        <div className="border-border bg-card rounded-xl border p-5 text-center sm:text-start">
                            <div className="flex flex-col items-center justify-between gap-2 sm:flex-row">
                                <span className="text-muted-foreground text-sm">
                                    Cancelled
                                </span>
                                <div className="rounded-lg bg-red-100 p-2 text-red-600">
                                    <CircleX className="size-5" />
                                </div>
                            </div>

                            <p className="mt-4 text-3xl font-semibold">
                                {statistics.cancelled}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                Appointment yang dibatalkan
                            </p>
                        </div>
                    </div>
                </section>
                {/* Nearest upcoming appointments */}
                <section className="border-border bg-card rounded-xl border text-center sm:text-start">
                    {/* Heading */}
                    <div className="border-border flex flex-col items-center justify-between gap-3 border-b p-5 sm:flex-row">
                        <div>
                            <h2 className="text-lg font-semibold">
                                Appointment Terdekat
                            </h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Jadwal berikutnya yang perlu Anda persiapkan.
                            </p>
                        </div>
                        <div className="text-muted-foreground flex items-center justify-center gap-2 text-sm">
                            <Clock3 className="size-4" />
                            Diurutkan berdasarkan waktu terdekat
                        </div>
                    </div>
                    {/* Appointment List */}
                    <div className="divide-border divide-y">
                        {nearestAppointments.length > 0 ? (
                            nearestAppointments
                                .slice(0, 5)
                                .map((appointment) => {
                                    return (
                                        <div
                                            key={appointment.id}

                                            className="hover:bg-muted/30 flex flex-col items-center gap-4 p-5 transition-colors sm:flex-row"
                                        >
                                            {/* Date block */}
                                            <div className="bg-primary/10 text-primary flex size-14 shrink-0 flex-col items-center justify-center rounded-xl">
                                                <span className="text-xl leading-none font-bold">
                                                    {appointment.appointment_date.slice(
                                                        8,
                                                        10,
                                                    )}
                                                </span>
                                                <span className="mt-1 text-xs uppercase">
                                                    {
                                                        displayDate(
                                                            appointment.appointment_date,
                                                        ).split(' ')[1]
                                                    }
                                                </span>
                                            </div>
                                            {/* Appointment information */}
                                            <div className="min-w-0 flex-1">
                                                {/* Title and Status */}
                                                <div className="flex flex-col items-center gap-2 sm:flex-row">
                                                    <h3 className="font-semibold wrap-break-word">
                                                        {appointment.title}
                                                    </h3>
                                                    <span
                                                        className={`rounded-full px-3 text-xs font-medium text-white capitalize ${appointmentStatusColor(appointment.effective_status)}`}
                                                    >
                                                        {
                                                            appointment.effective_status
                                                        }
                                                    </span>
                                                </div>
                                                <p className="text-muted-foreground mt-1 line-clamp-2 text-sm">
                                                    {appointment.description ||
                                                        'Tidak ada deskripsi.'}
                                                </p>
                                                {/* Appointment Metadata (Start Date, Duration, and Location) */}
                                                <div className="text-muted-foreground mt-3 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-xs sm:justify-start">
                                                    {/* Start Date */}
                                                    <span className="flex items-center gap-1.5">
                                                        <CalendarDays className="size-3.5" />
                                                        {displayDate(
                                                            appointment.appointment_date,
                                                        )}
                                                    </span>
                                                    {appointment.start_time !==
                                                        null && (
                                                        <span className="flex items-center gap-1.5">
                                                            <Clock3 className="size-3.5" />
                                                            {
                                                                appointment.start_time
                                                            }
                                                        </span>
                                                    )}
                                                    {/* Location */}
                                                    {appointment.location && (
                                                        <span className="flex items-center gap-1.5">
                                                            <MapPin className="size-3.5" />
                                                            {
                                                                appointment.location
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            {/* Duration */}
                                            <div className="shrink-0 sm:text-right">
                                                <p className="text-muted-foreground text-xs">
                                                    Durasi
                                                </p>
                                                <p className="text-sm font-medium">
                                                    {appointment.duration ===
                                                    null
                                                        ? 'Tidak ditentukan'
                                                        : appointment.duration +
                                                          ' menit'}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })
                        ) : (
                            <div className="flex flex-col items-center justify-center px-5 py-12 text-center">
                                <div className="bg-muted rounded-full p-4">
                                    <CalendarDays className="text-muted-foreground size-7" />
                                </div>
                                <h3 className="mt-4 font-semibold">
                                    Tidak ada appointment terdekat
                                </h3>
                                <p className="text-muted-foreground mt-1 max-w-sm text-sm">
                                    Belum ada jadwal mendatang. Buat appointment
                                    baru untuk menambahkan jadwal Anda.
                                </p>
                                <Button
                                    onClick={actions.create}
                                    disabled={!props.permissions.create}

                                    variant="outline"

                                    className="mt-4 gap-2"
                                >
                                    <Plus className="size-4" />
                                    Buat Appointment
                                </Button>
                            </div>
                        )}
                    </div>
                </section>
                {/* Add Appointment */}
                <Button
                    onClick={actions.create}
                    disabled={!props.permissions.create}

                    className="hover:text-white"

                    aria-label="Tambah Appointment"
                >
                    <div className="flex flex-row items-center">
                        <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
                        <p>Tambah Appointment</p>
                    </div>
                </Button>
                {/** Search Section */}
                <div className="flex w-full flex-col justify-between gap-5 lg:flex-row">
                    {/* Search Bar */}
                    <SearchBar
                        id="search_bar"

                        name="search_bar"

                        aria-label="Cari Appointment"

                        value={search}

                        onChange={(event) => setSearch(event.target.value)}

                        onKeyDown={(event) => {
                            if (event.key === 'Enter')
                                actions.change({ q: search }, true);
                        }}

                        placeholder="Cari Appointment yang anda inginkan..."
                    />
                    {/** Filter and Sort Section */}
                    <div className="flex w-auto flex-col items-end gap-5 md:flex-row">
                        {/* Appointment Status Filter */}
                        <div className="flex w-full min-w-0 items-start gap-2 md:max-w-50 md:min-w-50">
                            <Select
                                name="status_filter"
                                value={filters.status}
                                onValueChange={(status) =>
                                    actions.change({ status })
                                }
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex w-full items-center justify-between gap-5 capitalize">
                                        <SelectValue placeholder="Status Filter" />
                                        <Filter className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent className="capitalize">
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    {canonicalAppointmentStatuses

                                        .map((category) => (
                                            <SelectItem
                                                key={category}
                                                value={category}
                                                className="cursor-pointer"
                                            >
                                                {category}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {/* Sorting */}
                        <div className="flex w-full min-w-0 items-center gap-2 md:max-w-50 md:min-w-50">
                            <Select
                                name="sorting_status"
                                value={sortToken}
                                onValueChange={(value) => {
                                    const [sort, direction] =
                                        appointmentSort(value);
                                    actions.change({ sort, direction });
                                }}
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex items-center justify-between gap-5">
                                        <SelectValue placeholder="Sort By" />
                                        <ArrowUpDown className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    <SelectItem
                                        value="title_asc"
                                        className="cursor-pointer"
                                    >
                                        Title (A - Z)
                                    </SelectItem>
                                    <SelectItem
                                        value="title_desc"
                                        className="cursor-pointer"
                                    >
                                        Title (Z - A)
                                    </SelectItem>
                                    <SelectItem
                                        value="date_newewst"
                                        className="cursor-pointer"
                                    >
                                        Date (Newest)
                                    </SelectItem>
                                    <SelectItem
                                        value="date_oldest"
                                        className="cursor-pointer"
                                    >
                                        Date (Oldest)
                                    </SelectItem>
                                    <SelectItem
                                        value="start_date_asc"
                                        className="cursor-pointer"
                                    >
                                        Start Date (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="start_date_desc"
                                        className="cursor-pointer"
                                    >
                                        Start Date (Desc)
                                    </SelectItem>
                                    <SelectItem
                                        value="duration_asc"
                                        className="cursor-pointer"
                                    >
                                        Duration (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="duration_desc"
                                        className="cursor-pointer"
                                    >
                                        Duration (Desc)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {(['active', 'history'] as const).map((classification) => (
                        <Button
                            key={classification}
                            variant={
                                filters.classification === classification
                                    ? 'default'
                                    : 'outline'
                            }
                            aria-pressed={
                                filters.classification === classification
                            }
                            onClick={() => actions.change({ classification })}
                        >
                            {classification === 'active' ? 'Active' : 'History'}
                        </Button>
                    ))}
                    {filters.classification === null && (
                        <p className="text-muted-foreground text-xs">
                            Filter status mencari occurrence di seluruh grup
                        </p>
                    )}
                </div>
                {actions.error && (
                    <p role="alert" className="text-destructive text-sm">
                        {actions.error}
                    </p>
                )}
                {actions.uncertain && (
                    <div
                        role="alert"
                        className="border-border bg-muted rounded-md border p-3 text-sm"
                    >
                        <p>
                            Hasil permintaan sebelumnya belum dikonfirmasi.
                            Periksa data terbaru sebelum membuat permintaan
                            baru.
                        </p>
                        <Button variant="outline" onClick={actions.reconcile}>
                            Muat ulang daftar untuk pemeriksaan
                        </Button>
                        {actions.reviewed && (
                            <Button
                                variant="outline"
                                onClick={actions.acknowledge}
                            >
                                Saya sudah memeriksa hasil
                            </Button>
                        )}
                    </div>
                )}
                {/* Main Content Section */}
                <AppointmentTable
                    cards={appointments.data}

                    group={props.group}

                    focus={props.appointment}

                    loading={actions.loading}

                    onEdit={actions.edit}

                    onDelete={actions.remove}

                    onExpand={actions.expand}
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-muted-foreground text-sm">
                        {appointments.meta.total} grup/appointment dalam daftar
                        · Halaman {appointments.meta.current_page} /{' '}
                        {appointments.meta.last_page}
                    </p>
                    <select
                        aria-label="Jumlah per halaman"
                        value={filters.per_page}
                        onChange={(event) =>
                            actions.change({
                                per_page: Number(event.target.value),
                            })
                        }
                        className="border-border bg-card rounded-md border p-2"
                    >
                        {[15, 30, 50, 100].map((size) => (
                            <option key={size} value={size}>
                                {size}
                            </option>
                        ))}
                    </select>
                    <Button
                        variant="outline"
                        disabled={
                            actions.loading ||
                            appointments.meta.current_page <= 1
                        }
                        onClick={() =>
                            actions.change({
                                page: appointments.meta.current_page - 1,
                            })
                        }
                    >
                        Sebelumnya
                    </Button>
                    <Button
                        variant="outline"
                        disabled={
                            actions.loading ||
                            appointments.meta.current_page >=
                                appointments.meta.last_page
                        }
                        onClick={() =>
                            actions.change({
                                page: appointments.meta.current_page + 1,
                            })
                        }
                    >
                        Berikutnya
                    </Button>
                </div>
            </div>
        </>
    );
}
