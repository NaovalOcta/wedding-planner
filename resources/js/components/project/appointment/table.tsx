import AppointmentTableContent from './table-content';

import type {
    AppointmentCard,
    AppointmentGroupDetail,
    AppointmentOccurrenceDetail,
} from '@/types/project/appointment';

export type AppointmentTableProps = {
    cards: AppointmentCard[];

    group?: AppointmentGroupDetail;

    focus?: AppointmentOccurrenceDetail;

    loading?: boolean;

    onEdit: (id: string) => void;

    onDelete: (
        card:
            | AppointmentCard
            | AppointmentGroupDetail
            | AppointmentOccurrenceDetail,
    ) => void;

    onExpand: (id: string | null) => void;
};

export default function AppointmentTable({
    cards,
    group,
    focus,
    loading,
    onEdit,
    onDelete,
    onExpand,
}: AppointmentTableProps) {
    return (
        <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
            <div className="overflow-x-auto">
                {/* Main Table */}
                <table className="text-foreground w-full table-auto text-left text-sm">
                    {/* Header Tabel */}
                    <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                        <tr className="divide-border divide-x">
                            {/* Appointment Title */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-80 min-w-80 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Title
                                </div>
                            </th>

                            {/* Appointment Description */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-80 min-w-80 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Description
                                </div>
                            </th>

                            {/* Appointment Date */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Start Date
                                </div>
                            </th>

                            {/* Appointment Time */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Start Time
                                </div>
                            </th>

                            {/* Appointment Duration */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-30 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Duration
                                </div>
                            </th>

                            {/* Appointment Status */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Status
                                </div>
                            </th>

                            {/* Appointment Location */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Location
                                </div>
                            </th>

                            {/* Appointment Reminder */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Reminder
                                </div>
                            </th>

                            {/* Date Created */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Created Date
                                </div>
                            </th>

                            {/* Updated Date */}
                            <th scope="col" className="p-0 font-semibold">
                                <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                    Updated Date
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-border divide-x divide-y">
                        {loading ? (
                            <tr>
                                <td
                                    colSpan={10}
                                    className="text-muted-foreground px-5 py-8 text-center"
                                    role="status"
                                >
                                    Memuat Appointment…
                                </td>
                            </tr>
                        ) : (
                            <AppointmentTableContent
                                cards={cards}
                                group={group}
                                focus={focus}
                                onEdit={onEdit}
                                onDelete={onDelete}
                                onExpand={onExpand}
                            />
                        )}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
