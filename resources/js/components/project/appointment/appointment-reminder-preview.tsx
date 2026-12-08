import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import type { PreviewOccurrence } from '@/lib/appointment';

const jakartaDateTime = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta',
    dateStyle: 'medium',
    timeStyle: 'short',
});

export default function AppointmentReminderPreview({
    reminders,
}: {
    reminders: Pick<
        PreviewOccurrence,
        'sequence' | 'appointment_date' | 'due_at' | 'expired' | 'eligible'
    >[];
}) {
    const listId = useId();
    const [expanded, setExpanded] = useState(false);
    const scheduled = reminders.filter((reminder) => reminder.due_at !== null);
    const visible = expanded ? scheduled : scheduled.slice(0, 3);

    return (
        <div className="text-muted-foreground mt-2 space-y-2 text-xs">
            <p>Perkiraan pengingat (Asia/Jakarta); hasil server setelah simpan menjadi acuan.</p>
            {scheduled.length === 0 ? (
                <p role="status">Tidak ada jadwal pengingat.</p>
            ) : (
                <ol id={listId} className="space-y-1" aria-live="polite">
                    {visible.map(({ sequence, appointment_date, due_at, expired, eligible }) => (
                        <li key={sequence}>
                            {sequence}. {appointment_date}: {jakartaDateTime.format(new Date(due_at!))}
                            {expired ? ' — waktu pengingat sudah lewat' : !eligible ? ' — tidak aktif' : ''}
                        </li>
                    ))}
                </ol>
            )}
            {scheduled.length > 3 && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-expanded={expanded}
                    aria-controls={listId}
                    onClick={() => setExpanded((current) => !current)}
                >
                    {expanded ? 'Tampilkan tiga pengingat' : `Tampilkan semua pengingat (${scheduled.length})`}
                </Button>
            )}
        </div>
    );
}
