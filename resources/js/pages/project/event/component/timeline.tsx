import { Badge } from '@/components/ui/badge';
import { Clock, CheckCircle2, Circle, AlertCircle, XCircle } from 'lucide-react';
import { EventRundownItem } from '@/types/project/event_rundown';

type EventRundownTimelineProps = {
  items: EventRundownItem[];
  eventStatus: string;
};

export default function EventRundownTimeline({
  items,
  eventStatus,
}: EventRundownTimelineProps) {
  /**
   * Get status color based on event status 
   */
  const getStatusBadge = (status: string) => {
    switch (status?.toLowerCase()) {
      case 'finished':
        return {
          color: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/30',
          dotColor: 'bg-emerald-500 ring-emerald-100 dark:ring-emerald-950',
          icon: <CheckCircle2 className="size-3.5 mr-1" />,
          label: 'Finished',
        };
      case 'planned':
        return {
          color: 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-500/30',
          dotColor: 'bg-blue-500 ring-blue-100 dark:ring-blue-950',
          icon: <Circle className="size-3.5 mr-1" />,
          label: 'Planned',
        };
      case 'pending':
        return {
          color: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/30',
          dotColor: 'bg-amber-500 ring-amber-100 dark:ring-amber-950',
          icon: <AlertCircle className="size-3.5 mr-1" />,
          label: 'Pending',
        };
      case 'canceled':
      default:
        return {
          color: 'bg-red-500/15 text-red-600 dark:text-red-400 border-red-500/30',
          dotColor: 'bg-red-500 ring-red-100 dark:ring-red-950',
          icon: <XCircle className="size-3.5 mr-1" />,
          label: 'Canceled',
        };
    }
  };

  /**
   * Format DateTimeLocal into Date format
   * Example: 2027-10-10
   */
  const getRundownDate = (date: Date): string => {
    if (!(date instanceof Date) || isNaN(date.getTime())) return "";

    const pad = (num: number) => String(num).padStart(2, '0');
    const year = date.getFullYear();
    const month = pad(date.getMonth() + 1);
    const day = pad(date.getDate());

    return `${year}-${month}-${day}`;
  };

  /**
   * Format DateTimeocal into Time format
   * Example: 10:00
   */
  const getEventTimeDate = (date: Date): string => {
    if (!(date instanceof Date) || isNaN(date.getTime())) return "";

    const pad = (num: number) => String(num).padStart(2, '0');
    const hours = pad(date.getHours());
    const minutes = pad(date.getMinutes());

    return `${hours}:${minutes}`;
  };

  /**
   * Return an empty rundown info
   * IF no rundown is planned 
   */
  if (!items || items.length === 0) {
    return (
      <div className="w-full py-12 text-center rounded-xl border border-dashed border-border bg-card">
        <p className="text-muted-foreground text-sm">Belum ada rundown kegiatan yang dicatat.</p>
      </div>
    );
  }

  return (
    <div className="relative pl-4 sm:pl-6 my-6 space-y-8 before:absolute before:left-2.5 sm:before:left-3.5 before:top-3 before:bottom-3 before:w-0.5 before:bg-border">
      {items.map((item, index) => {
        const statusConfig = getStatusBadge(eventStatus);

        return (
          <div key={item.id || index} className="relative group flex flex-col sm:flex-row gap-4 items-start">
            {/* Timeline Node Dot */}
            <div
              className={`absolute -left-4 sm:-left-6 top-1.5 size-5 sm:size-6 rounded-full border-2 border-background ring-4 ${statusConfig.dotColor} flex items-center justify-center transition-transform group-hover:scale-110`}
            />

            {/* Content Card */}
            <div className="w-full ml-4 sm:ml-2 p-4 sm:p-5 rounded-xl border border-border bg-card shadow-sm hover:shadow-md transition-all duration-200">
              <div className="flex flex-col md:flex-row md:items-center justify-between gap-2 pb-3 border-b border-border/60">
                {/* Waktu & Durasi */}
                <div className="flex items-center gap-2 text-primary font-medium text-sm sm:text-base">
                  <Clock className="size-4 text-muted-foreground" />
                  <span>
                    {getRundownDate(item.start_at) || '00:00'} - {getRundownDate(item.end_at) || '00:00'}
                  </span>
                  <span>
                    {getEventTimeDate(item.start_at) || '00:00'} - {getEventTimeDate(item.end_at) || '00:00'}
                  </span>
                </div>

                {/* Status */}
                <div className="flex items-center justify-between sm:justify-end gap-3">
                  <Badge variant="outline" className={`capitalize px-2.5 py-0.5 flex items-center font-medium ${statusConfig.color}`}>
                    {statusConfig.icon}
                    {eventStatus || statusConfig.label}
                  </Badge>
                </div>
              </div>

              {/* Title & Detail */}
              <div className="pt-3 space-y-2">
                <h3 className="text-lg font-semibold text-foreground tracking-tight">
                  {item.activity_name}
                </h3>
              </div>
            </div>
          </div>
        );
      })}
    </div>
  );
}