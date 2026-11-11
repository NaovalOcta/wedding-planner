export type SavedAppointmentReminder = {
    occurrence_id: string;
    due_at: string | null;
    expired: boolean;
    warning: string | null;
};

export default function ReminderAssessments({
    assessments,
}: {
    assessments: SavedAppointmentReminder[];
}) {
    const warnings = assessments.filter(
        (item) => item.expired || item.warning !== null,
    );
    if (warnings.length === 0) return null;
    return (
        <div
            role="status"
            className="border-border bg-muted text-muted-foreground rounded-lg border p-3 text-sm"
        >
            <p>Penilaian pengingat dari server (Asia/Jakarta)</p>
            {warnings.map((item) => (
                <p
                    key={item.occurrence_id}
                    data-occurrence-id={item.occurrence_id}
                >
                    Appointment {item.occurrence_id}: waktu pengingat sudah
                    lewat
                    {item.due_at ? ` (${item.due_at.replace('T', ' ')})` : ''}.
                    Data tersimpan; pengingat tidak dijanjikan terkirim.
                </p>
            ))}
        </div>
    );
}
