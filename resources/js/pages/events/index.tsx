import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ArrowLeft, CalendarDays, Loader2, Plus } from 'lucide-react';
import { EventTable } from '@/components/events/event-table';
import { ManagementPagination } from '@/components/project/management-pagination';
import { EventCommandSheet } from '@/components/events/event-command-sheet';
import EventForm from '@/components/events/event-form';
import { Button } from '@/components/ui/button';
import { useEventCommand } from '@/hooks/use-event-command';
import { scopedWeddingId, safeInternalPath } from '@/lib/event-scope';
import { eventsIndexRoute } from '@/lib/event-routes';
import { decodePaginatorLabel } from '@/lib/paginator-label';
import type { EventIndexProps, EventStatusValue } from '@/types/events';
import type { NavigationContext } from '@/types/navigation';

const STATUS_OPTIONS: { value: string; label: string }[] = [
    { value: 'all', label: 'Semua Status' },
    { value: 'Draft', label: 'Draft' },
    { value: 'Scheduled', label: 'Scheduled' },
    { value: 'Completed', label: 'Completed' },
    { value: 'Cancelled', label: 'Cancelled' },
];

const PER_PAGE_OPTIONS = [10, 20, 50, 100];

export default function EventIndexPage(props: EventIndexProps) {
    const { props: pageProps } = usePage<{
        navigationContext?: NavigationContext | null;
    }>();
    const context = pageProps.navigationContext ?? null;
    const wedding = scopedWeddingId(context);
    const backHref = wedding
        ? safeInternalPath(context?.returnTarget ?? context?.dashboardTarget)
        : null;
    const [loading, setLoading] = useState(false);

    const { filters, events, permissions } = props;
    const deletedView = filters.deleted === 'only';
    const [createOpen, setCreateOpen] = useState(false);
    const [dirty, setDirty] = useState(false);
    const command = useEventCommand();

    useEffect(() => {
        if (command.state.phase === 'saved') {
            setCreateOpen(false);
            command.dismiss();
        }
    }, [command]);

    const visit = (patch: {
        status?: EventStatusValue | null;
        deleted?: 'active' | 'only';
        per_page?: number;
        page?: number;
    }) => {
        if (!wedding) {
            return;
        }
        const next = {
            status: patch.status === undefined ? filters.status : patch.status,
            deleted: patch.deleted ?? filters.deleted,
            per_page: patch.per_page ?? filters.per_page,
        };
        const query: Record<string, string | number> = {
            deleted: next.deleted,
            per_page: next.per_page,
        };
        if (next.status) {
            query.status = next.status;
        }
        if (patch.page && patch.page > 1) {
            query.page = patch.page;
        }
        router.visit(eventsIndexRoute(wedding, query).url, {
            preserveScroll: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    return (
        <>
            <Head title="Event Management" />
            <div className="m-5 space-y-6 sm:m-8">
                {backHref ? (
                    <Link
                        href={backHref}
                        className="text-muted-foreground hover:text-accent inline-flex w-fit items-center gap-2 rounded-lg text-sm"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke Wedding
                    </Link>
                ) : null}
                <div className="flex flex-col gap-2">
                    <h1 className="text-foreground text-3xl font-semibold">
                        Event Management
                    </h1>
                    <p className="text-muted-foreground">
                        Kelola event pernikahan. Waktu ditampilkan dalam WIB
                        (Asia/Jakarta).
                    </p>
                </div>
                {!deletedView &&
                permissions.create &&
                wedding &&
                !createOpen ? (
                    <Button
                        type="button"
                        onClick={() => setCreateOpen(true)}
                        className="w-fit"
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Tambah Event
                    </Button>
                ) : null}
                {deletedView ? (
                    <p
                        role="status"
                        className="border-border bg-muted/40 text-muted-foreground rounded-lg border px-4 py-2 text-sm"
                    >
                        Menampilkan event terhapus. Halaman ini hanya-baca.
                    </p>
                ) : null}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div className="flex flex-col gap-1 sm:flex-row sm:items-center sm:gap-4">
                        <label
                            className="text-muted-foreground text-sm"
                            htmlFor="status-filter"
                        >
                            Status
                        </label>
                        <select
                            id="status-filter"
                            name="status"
                            className="border-border bg-card rounded-lg border px-3 py-2 text-sm"
                            value={filters.status ?? 'all'}
                            onChange={(event) => {
                                const value = event.target.value;
                                visit({
                                    status:
                                        value === 'all'
                                            ? null
                                            : (value as EventStatusValue),
                                });
                            }}
                        >
                            {STATUS_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        {permissions.view_deleted ? (
                            <>
                                <label
                                    className="text-muted-foreground text-sm"
                                    htmlFor="deleted-filter"
                                >
                                    Rentang
                                </label>
                                <select
                                    id="deleted-filter"
                                    name="deleted"
                                    className="border-border bg-card rounded-lg border px-3 py-2 text-sm"
                                    value={filters.deleted}
                                    onChange={(event) =>
                                        visit({
                                            deleted: event.target.value as
                                                | 'active'
                                                | 'only',
                                        })
                                    }
                                >
                                    <option value="active">Active</option>
                                    <option value="only">Deleted</option>
                                </select>
                            </>
                        ) : null}
                    </div>
                    <div className="flex items-center gap-2">
                        <label
                            className="text-muted-foreground text-sm"
                            htmlFor="per_page-filter"
                        >
                            Tampilkan
                        </label>
                        <select
                            id="per_page-filter"
                            name="per_page"
                            className="border-border bg-card rounded-lg border px-3 py-2 text-sm"
                            value={String(filters.per_page)}
                            onChange={(event) =>
                                visit({ per_page: Number(event.target.value) })
                            }
                        >
                            {PER_PAGE_OPTIONS.map((size) => (
                                <option key={size} value={String(size)}>
                                    {size}
                                </option>
                            ))}
                        </select>
                        <span className="text-muted-foreground text-sm">
                            baris per halaman
                        </span>
                        {loading ? (
                            <span
                                role="status"
                                aria-live="polite"
                                className="text-muted-foreground inline-flex items-center gap-1 text-sm"
                            >
                                <Loader2
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                                Memuat…
                            </span>
                        ) : null}
                    </div>
                </div>
                {events.data.length === 0 ? (
                    <div className="border-border flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-12 text-center">
                        <CalendarDays
                            className="text-muted-foreground size-8"
                            aria-hidden="true"
                        />
                        <p className="font-medium">Belum ada event</p>
                        <p className="text-muted-foreground text-sm">
                            {deletedView
                                ? 'Tidak ada event terhapus untuk Wedding ini.'
                                : 'Tidak ada event yang cocok dengan filter ini.'}
                        </p>
                    </div>
                ) : wedding ? (
                    <EventTable
                        events={events.data}
                        weddingId={wedding}
                        listReturn={{
                            ...(filters.status ? { status: filters.status } : {}),
                            ...(filters.deleted === 'only' ? { deleted: 'only' } : {}),
                            ...(filters.per_page !== 20 ? { per_page: filters.per_page } : {}),
                            ...(events.meta.current_page > 1 ? { page: events.meta.current_page } : {}),
                        }}
                    />
                ) : null}
                <ManagementPagination
                    meta={events.meta}
                    unit="event"
                    label="Event pagination"
                    busy={loading}
                    onPage={(page) => visit({ page })}
                    pageLinks={<ul className="flex flex-wrap items-center gap-1">
                        {events.links.slice(1, -1).map((link, index) => {
                            const label = decodePaginatorLabel(link.label);
                            if (link.url === null) {
                                return (
                                    <li key={index}>
                                        <span
                                            aria-hidden="true"
                                            className="text-muted-foreground inline-flex min-w-9 justify-center rounded-md px-2 py-1 text-sm"
                                        >
                                            {label}
                                        </span>
                                    </li>
                                );
                            }

                            return (
                                <li key={index}>
                                    <Link
                                        href={link.url}
                                        aria-current={
                                            link.active ? 'page' : undefined
                                        }
                                        className={`inline-flex min-w-9 justify-center rounded-md px-2 py-1 text-sm ${
                                            link.active
                                                ? 'bg-primary text-primary-foreground'
                                                : 'text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                                        }`}
                                    >
                                        {label}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>}
                />
                <EventCommandSheet
                    open={createOpen}
                    onOpenChange={(next) => {
                        if (!next) {
                            command.dismiss();
                            setDirty(false);
                            setCreateOpen(false);
                        }
                    }}
                    title="Tambah Event"
                    description="Lengkapi data dibawah untuk membuat event baru."
                    dirty={dirty}
                    state={command.state}
                    onConfirmWarning={command.confirmWarning}
                    onBackToEditor={command.dismiss}
                    onReviewLatest={
                        wedding
                            ? () => {
                                  setCreateOpen(false);
                                  command.reviewLatest(
                                      eventsIndexRoute(wedding).url,
                                  );
                              }
                            : undefined
                    }
                    onReset={() => {
                        command.dismiss();
                        setCreateOpen(false);
                    }}
                >
                    <EventForm
                        mode="create"
                        serverNow={props.serverNow}
                        pending={command.pending}
                        errors={command.state.errors}
                        onSubmit={(fields, intent) =>
                            command.submit(
                                { kind: 'create', intent: intent ?? 'draft' },
                                fields,
                            )
                        }
                        onCancel={() => {
                            command.dismiss();
                            setDirty(false);
                            setCreateOpen(false);
                        }}
                        onDirtyChange={setDirty}
                    />
                </EventCommandSheet>
            </div>
        </>
    );
}
