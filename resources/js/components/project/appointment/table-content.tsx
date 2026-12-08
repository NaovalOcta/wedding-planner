import { Fragment } from 'react';

import { Button } from '@/components/ui/button';

import { ChevronDown, ChevronRight, Pencil, Trash2Icon } from 'lucide-react';

import type { AppointmentTableProps } from './table';

import type {
    AppointmentCard,
    AppointmentOccurrence,
    AppointmentOccurrenceDetail,
} from '@/types/project/appointment';

import { displayDate } from '@/lib/budget';

export function appointmentStatusColor(status: string): string {
    return (
        (
            {
                upcoming: 'bg-blue-500',
                ongoing: 'bg-yellow-600',
                completed: 'bg-emerald-600',
                cancelled: 'bg-red-600',
            } as Record<string, string>
        )[status] ?? ''
    );
}

function timestamp(value: string | null): string {
    return value === null
        ? '—'
        : new Intl.DateTimeFormat('id-ID', {
              timeZone: 'Asia/Jakarta',
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value));
}

export default function AppointmentTableContent({
    cards,
    group,
    focus,
    onEdit,
    onDelete,
    onExpand,
}: AppointmentTableProps) {
    const row = (
        appointment: AppointmentOccurrence | AppointmentOccurrenceDetail,
        card?: AppointmentCard,
        child = false,
    ) => {
        const capabilities =
            'permissions' in appointment ? appointment.permissions : undefined;

        return (
            <tr
                key={`${child ? 'child:' : ''}${appointment.id}`}
                data-appointment-id={appointment.id}
                className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors ${child ? 'bg-muted/10' : ''} ${focus?.id === appointment.id ? 'bg-primary/5' : ''}`}
            >
                {/* Appointment Title */}
                <td className="group max-w-40 cursor-pointer truncate px-5 py-4 font-semibold whitespace-nowrap">
                    <div className="flex flex-row items-center justify-between gap-5">
                        {/* Title */}
                        <div className="item-start flex flex-col truncate">
                            {card?.kind === 'recurring' && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-expanded={group?.id === card.group_id}
                                    aria-label={`Tampilkan recurrence ${appointment.title}`}
                                    onClick={() =>
                                        onExpand(
                                            group?.id === card.group_id
                                                ? null
                                                : card.group_id,
                                        )
                                    }
                                >
                                    {group?.id === card.group_id ? (
                                        <ChevronDown className="size-4" />
                                    ) : (
                                        <ChevronRight className="size-4" />
                                    )}
                                </Button>
                            )}
                            {appointment.title}
                            {card?.kind === 'recurring' && (
                                <span className="text-muted-foreground text-xs font-normal">
                                    {card.surviving_count} occurrence
                                </span>
                            )}
                            {card?.match?.representative_matches === false && (
                                <span className="text-muted-foreground text-xs font-normal">
                                    Ada occurrence yang cocok
                                </span>
                            )}
                        </div>
                        <div className="flex flex-row gap-2">
                            {(card?.permissions.update ??
                                capabilities?.update) && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Edit ${appointment.title}`}
                                    onClick={() => onEdit(appointment.id)}
                                >
                                    <Pencil className="size-4.5" />
                                </Button>
                            )}
                            {card?.permissions.delete && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={
                                        card.kind === 'recurring'
                                            ? 'Hapus seluruh recurrence group'
                                            : `Hapus ${appointment.title}`
                                    }
                                    onClick={() => onDelete(card)}
                                >
                                    <Trash2Icon className="size-4.5" />
                                </Button>
                            )}
                            {!card &&
                                'permissions' in appointment &&
                                appointment.permissions.delete_individual && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Hapus ${appointment.title}`}
                                        onClick={() => onDelete(appointment)}
                                    >
                                        <Trash2Icon className="size-4.5" />
                                    </Button>
                                )}
                        </div>
                    </div>
                </td>

                {/* Description */}
                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                    {appointment.description || '-'}
                </td>

                {/* Start Date */}
                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                    <div className="flex items-center gap-2">
                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                        <span>
                            {appointment.appointment_date
                                ? displayDate(appointment.appointment_date)
                                : '—'}
                        </span>
                    </div>
                </td>

                {/* Start Time */}
                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                    <div className="flex items-center gap-2">
                        <i className="fa-regular fa-clock fa-fw text-xs" />
                        <span>{appointment.start_time || '-:-'}</span>
                    </div>
                </td>

                {/* Duration */}
                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                    {appointment.duration === null
                        ? '-'
                        : appointment.duration + ' menit'}
                </td>

                {/* Status */}
                <td className="max-w-45 truncate px-5 py-4 whitespace-nowrap">
                    <div
                        className={`border-border flex items-center justify-center gap-2 rounded-sm border py-0.5 text-white capitalize shadow-sm ${appointmentStatusColor(appointment.effective_status ?? 'upcoming')}`}
                    >
                        {appointment.effective_status || 'upcoming'}
                    </div>
                </td>

                {/* Location */}
                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                    {appointment.location || '-'}
                </td>

                {/* Reminder */}
                <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap capitalize">
                    {appointment.reminder_preset || 'None'}
                </td>

                {/* Date Created */}
                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                    <div className="flex items-center gap-2">
                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                        <span>
                            {appointment.created_at
                                ? timestamp(appointment.created_at)
                                : '—'}
                        </span>
                    </div>
                </td>

                {/* Updated At */}
                <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                    <div className="flex items-center gap-2">
                        <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                        <span>
                            {appointment.updated_at
                                ? timestamp(appointment.updated_at)
                                : '—'}
                        </span>
                    </div>
                </td>
            </tr>
        );
    };

    return (
        <>
            <tbody aria-label="Hasil filter Appointment" className="divide-border divide-x divide-y">
            {cards.map((card) => (
                <Fragment key={card.key}>
                    {row(card.representative, card)}
                    {group?.id === card.group_id && (
                        <>
                            <tr>
                                <td
                                    colSpan={10}
                                    className="text-muted-foreground px-5 py-3 text-xs"
                                >
                                    Anchor {group.anchor_date}; setiap{' '}
                                    {group.recurrence_interval}{' '}
                                    {group.recurrence_unit};{' '}
                                    {group.surviving_count} tersisa dari{' '}
                                    {group.requested_count}. Seluruh occurrence
                                    ditampilkan.
                                </td>
                            </tr>
                            {group.occurrences.map((appointment) =>
                                row(appointment, undefined, true),
                            )}
                        </>
                    )}
                </Fragment>
            ))}
            {cards.length === 0 && (
                <tr>
                    <td
                        colSpan={10}
                        className="text-muted-foreground px-5 py-8 text-center"
                    >
                        Tidak ada Appointment yang cocok dengan filter.
                    </td>
                </tr>
            )}
            {focus &&
                !cards.some((card) => card.representative.id === focus.id) &&
                !group?.occurrences.some(
                    (appointment) => appointment.id === focus.id,
                ) && (
                    <>
                        <tr>
                            <td
                                colSpan={10}
                                className="text-muted-foreground px-5 py-3"
                            >
                                Appointment yang dibuka berada di luar hasil
                                saat ini; tidak termasuk total daftar.
                            </td>
                        </tr>
                        {row(focus)}
                    </>
                )}
            </tbody>
            {group && !cards.some((card) => card.group_id === group.id) && (
                <tbody aria-label="Recurrence group di luar hasil filter" className="border-border border-t divide-y">
                    <tr>
                        <td colSpan={10} className="text-muted-foreground px-5 py-3">
                            Recurrence group yang dibuka berada di luar hasil
                            saat ini ({group.surviving_count} occurrence; tidak
                            termasuk total daftar).
                            {group.permissions.delete && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => onDelete(group)}
                                >
                                    Hapus seluruh recurrence group
                                </Button>
                            )}
                        </td>
                    </tr>
                    {group.occurrences.map((appointment) =>
                        row(appointment, undefined, true),
                    )}
                </tbody>
            )}
        </>
    );
}
