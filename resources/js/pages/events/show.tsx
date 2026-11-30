import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    ArrowLeft,
    CalendarDays,
    MapPin,
    Trash2,
    Pencil,
    CalendarClock,
    CalendarRange,
} from 'lucide-react';
import { EventStatusBadge } from '@/components/events/event-status-badge';
import EventLifecycleActions from '@/components/events/event-lifecycle-actions';
import { RundownTable } from '@/components/events/rundown-table';
import { EventCommandSheet } from '@/components/events/event-command-sheet';
import EventForm from '@/components/events/event-form';
import RundownForm from '@/components/events/rundown-form';
import EventRescheduleForm from '@/components/events/event-reschedule-form';
import { Button } from '@/components/ui/button';
import { useEventCommand } from '@/hooks/use-event-command';
import { scopedWeddingId, safeInternalPath } from '@/lib/event-scope';
import { eventsIndexRoute, eventShowRoute } from '@/lib/event-routes';
import { formatWibDateTime } from '@/lib/event-datetime';
import type { EventShowProps, RundownWire } from '@/types/events';
import type { NavigationContext } from '@/types/navigation';

export default function EventShowPage({
    event,
    rundown,
    warnings,
    serverNow,
}: EventShowProps) {
    const { props: pageProps } = usePage<{
        navigationContext?: NavigationContext | null;
    }>();
    const context = pageProps.navigationContext ?? null;
    const wedding = scopedWeddingId(context);
    const deleted = event.deleted_at !== null;
    const backHref = wedding
        ? eventsIndexRoute(wedding, deleted ? { deleted: 'only' } : undefined)
              .url
        : safeInternalPath(context?.fallbackTarget);
    const [editor, setEditor] = useState<
        'update' | 'schedule' | 'reschedule' | null
    >(null);
    const [rundownEditor, setRundownEditor] = useState<
        'create' | RundownWire | null
    >(null);
    const [dirty, setDirty] = useState(false);
    const [rundownDirty, setRundownDirty] = useState(false);
    const [rescheduleDirty, setRescheduleDirty] = useState(false);
    const command = useEventCommand();

    useEffect(() => {
        if (command.state.phase === 'saved') {
            setEditor(null);
            setRundownEditor(null);
            setDirty(false);
            setRundownDirty(false);
            command.dismiss();
        }
    }, [command]);

    const reviewLatest = () => {
        if (!wedding) {
            return;
        }
        setEditor(null);
        command.reviewLatest(eventShowRoute(wedding, event.id).url);
    };

    const eventButtons =
        !deleted && (event.permissions.update || event.permissions.schedule) ? (
            <div className="flex flex-wrap gap-2">
                {event.permissions.update ? (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setEditor('update')}
                        >
                            <Pencil className="size-4" aria-hidden="true" />
                            Edit Event
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setEditor('reschedule')}
                        >
                            <CalendarRange
                                className="size-4"
                                aria-hidden="true"
                            />
                            Ubah Jadwal
                        </Button>
                    </>
                ) : null}
                {event.permissions.schedule ? (
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => setEditor('schedule')}
                    >
                        <CalendarClock className="size-4" aria-hidden="true" />
                        Jadwalkan Event
                    </Button>
                ) : null}
            </div>
        ) : null;

    return (
        <>
            <Head title={event.title} />
            <div className="m-5 space-y-6 sm:m-8">
                {backHref ? (
                    <Link
                        href={backHref}
                        className="text-muted-foreground hover:text-accent inline-flex w-fit items-center gap-2 rounded-lg text-sm"
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke Daftar Event
                    </Link>
                ) : null}
                {deleted ? (
                    <div
                        role="status"
                        className="border-destructive/40 bg-destructive/10 text-destructive flex items-start gap-3 rounded-xl border p-4 text-sm"
                    >
                        <Trash2
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <div>
                            <p className="font-medium">
                                Event ini telah dihapus.
                            </p>
                            <p>
                                Halaman ini hanya-baca. Pulihkan event terlebih
                                dahulu untuk mengubahnya.
                            </p>
                        </div>
                    </div>
                ) : null}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <h1 className="text-foreground text-3xl font-semibold">
                            {event.title}
                        </h1>
                        <div className="text-muted-foreground flex flex-wrap items-center gap-3 text-sm">
                            {event.start_at ? (
                                <span className="inline-flex items-center gap-1.5">
                                    <CalendarDays
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {formatWibDateTime(event.start_at)} –{' '}
                                    {event.end_at
                                        ? formatWibDateTime(event.end_at)
                                        : ''}{' '}
                                    WIB
                                </span>
                            ) : (
                                <span>Belum dijadwalkan</span>
                            )}
                            {event.location ? (
                                <span className="inline-flex items-center gap-1.5">
                                    <MapPin
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    {event.location}
                                </span>
                            ) : null}
                        </div>
                    </div>
                    <div className="flex flex-col items-start gap-3 sm:items-end">
                        <EventStatusBadge status={event.status} />
                        {eventButtons}
                        <EventLifecycleActions
                            event={event}
                            pending={command.pending}
                            errors={command.state.errors}
                            execute={(lifecycleCommand, fields) =>
                                command.submit(
                                    lifecycleCommand,
                                    fields ?? {},
                                    event.version,
                                )
                            }
                        />
                    </div>
                </div>
                {event.description ? (
                    <p className="text-muted-foreground max-w-3xl">
                        {event.description}
                    </p>
                ) : null}
                {event.cancellation_reason ? (
                    <p className="text-muted-foreground max-w-3xl text-sm">
                        <span className="font-medium">Alasan pembatalan: </span>
                        {event.cancellation_reason}
                    </p>
                ) : null}
                {warnings.length > 0 ? (
                    <section
                        aria-label="Peringatan"
                        className="max-w-3xl space-y-2 rounded-xl border border-amber-500/40 bg-amber-500/10 p-4"
                    >
                        <h2 className="text-sm font-semibold text-amber-700 dark:text-amber-400">
                            Peringatan dari server
                        </h2>
                        <ul className="list-inside list-disc space-y-1 text-sm text-amber-800 dark:text-amber-300">
                            {warnings.map((warning, index) => (
                                <li key={`${warning.code}-${index}`}>
                                    <code className="rounded bg-black/5 px-1 text-xs dark:bg-white/10">
                                        {warning.code}
                                    </code>{' '}
                                    {warning.message}
                                </li>
                            ))}
                        </ul>
                    </section>
                ) : null}
                {!deleted && event.permissions.manage_rundown ? (
                    <div className="flex items-center justify-between gap-3">
                        <h2 className="text-foreground text-lg font-semibold">
                            Rundown
                        </h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => setRundownEditor('create')}
                        >
                            Tambah Item
                        </Button>
                    </div>
                ) : (
                    <h2 className="text-foreground text-lg font-semibold">
                        Rundown
                    </h2>
                )}
                <RundownTable
                    rundown={rundown}
                    deleted={deleted}
                    onEdit={
                        !deleted && event.permissions.manage_rundown
                            ? (item) => setRundownEditor(item)
                            : undefined
                    }
                    onDelete={
                        !deleted && event.permissions.manage_rundown
                            ? (item) => {
                                  if (
                                      window.confirm(
                                          `Hapus item rundown "${item.activity_name}"?`,
                                      )
                                  ) {
                                      command.submit(
                                          {
                                              kind: 'rundown_delete',
                                              event: event.id,
                                              rundownItem: item.id,
                                          },
                                          { confirmed: true },
                                          event.version,
                                      );
                                  }
                              }
                            : undefined
                    }
                />
                <EventCommandSheet
                    open={rundownEditor !== null}
                    onOpenChange={(next) => {
                        if (!next) {
                            command.dismiss();
                            setRundownDirty(false);
                            setRundownEditor(null);
                        }
                    }}
                    title={
                        rundownEditor === 'create'
                            ? 'Tambah Item Rundown'
                            : 'Edit Item Rundown'
                    }
                    description="Waktu dalam WIB (Asia/Jakarta)."
                    dirty={rundownDirty}
                    state={command.state}
                    onConfirmWarning={command.confirmWarning}
                    onBackToEditor={command.dismiss}
                    onReviewLatest={reviewLatest}
                    onReset={() => {
                        command.dismiss();
                        setRundownDirty(false);
                        setRundownEditor(null);
                    }}
                >
                    {rundownEditor ? (
                        <RundownForm
                            key={
                                rundownEditor === 'create'
                                    ? 'create'
                                    : `edit-${rundownEditor.id}`
                            }
                            mode={
                                rundownEditor === 'create' ? 'create' : 'update'
                            }
                            initial={
                                rundownEditor === 'create'
                                    ? undefined
                                    : rundownEditor
                            }
                            pending={command.pending}
                            errors={command.state.errors}
                            onSubmit={(fields) => {
                                if (rundownEditor === 'create') {
                                    command.submit(
                                        {
                                            kind: 'rundown_create',
                                            event: event.id,
                                        },
                                        fields,
                                        event.version,
                                    );
                                    return;
                                }
                                command.submit(
                                    {
                                        kind: 'rundown_update',
                                        event: event.id,
                                        rundownItem: rundownEditor.id,
                                    },
                                    fields,
                                    event.version,
                                );
                            }}
                            onCancel={() => {
                                command.dismiss();
                                setRundownDirty(false);
                                setRundownEditor(null);
                            }}
                            onDirtyChange={setRundownDirty}
                        />
                    ) : null}
                </EventCommandSheet>
                <EventCommandSheet
                    open={editor !== null}
                    onOpenChange={(next) => {
                        if (!next) {
                            command.dismiss();
                            setDirty(false);
                            setRescheduleDirty(false);
                            setEditor(null);
                        }
                    }}
                    title={
                        editor === 'schedule'
                            ? 'Jadwalkan Event'
                            : editor === 'reschedule'
                              ? 'Ubah Jadwal Event'
                              : 'Edit Event'
                    }
                    description={
                        editor === 'schedule'
                            ? 'Tentukan jadwal akhir Event ini.'
                            : editor === 'reschedule'
                              ? 'Ubah waktu parent dan item rundown secara atomik.'
                              : 'Ubah data event. Waktu dalam WIB.'
                    }
                    dirty={editor === 'reschedule' ? rescheduleDirty : dirty}
                    state={command.state}
                    onConfirmWarning={command.confirmWarning}
                    onBackToEditor={command.dismiss}
                    onReviewLatest={reviewLatest}
                    onReset={() => {
                        command.dismiss();
                        setDirty(false);
                        setRescheduleDirty(false);
                        setEditor(null);
                    }}
                >
                    {editor === 'reschedule' ? (
                        <EventRescheduleForm
                            key={`reschedule-${event.version}`}
                            event={event}
                            rundown={rundown}
                            pending={command.pending}
                            errors={command.state.errors}
                            onSubmit={(fields) =>
                                command.submit(
                                    { kind: 'reschedule', event: event.id },
                                    fields,
                                    event.version,
                                )
                            }
                            onCancel={() => {
                                command.dismiss();
                                setRescheduleDirty(false);
                                setEditor(null);
                            }}
                            onDirtyChange={setRescheduleDirty}
                        />
                    ) : editor ? (
                        <EventForm
                            key={editor}
                            mode={editor}
                            initial={{
                                title: event.title,
                                description: event.description,
                                location: event.location,
                                start_at: event.start_at,
                                end_at: event.end_at,
                            }}
                            serverNow={serverNow}
                            pending={command.pending}
                            errors={command.state.errors}
                            onSubmit={(fields) => {
                                if (editor === 'schedule') {
                                    command.submit(
                                        { kind: 'schedule', event: event.id },
                                        fields,
                                        event.version,
                                    );
                                    return;
                                }
                                command.submit(
                                    { kind: 'update', event: event.id },
                                    fields,
                                    event.version,
                                );
                            }}
                            onCancel={() => {
                                command.dismiss();
                                setDirty(false);
                                setEditor(null);
                            }}
                            onDirtyChange={setDirty}
                        />
                    ) : null}
                </EventCommandSheet>
            </div>
        </>
    );
}
