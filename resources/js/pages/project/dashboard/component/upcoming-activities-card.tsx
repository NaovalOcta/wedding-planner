import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { CalendarClock, ArrowUpRight, MapPin, Clock, CalendarDays } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { EventItem } from '@/types/project/event';

type UpcomingActivitiesCardProps = {
  events: EventItem[];
  eventRouteUrl: string;
}

export default function UpcomingActivitiesCard({
  events,
  eventRouteUrl,
}: UpcomingActivitiesCardProps) {
  /**
   * Get Upcoming Events based on the neareest event
   */
  const upcomingEvents = useMemo(() => {
    return [...events]
      .filter((e) => e.status !== 'canceled')
      .sort((a, b) => new Date(a.start_at).getTime() - new Date(b.start_at).getTime())
      .slice(0, 4);
  }, [events]);

  /**
   * Format to readable format Date
   */
  const formatDate = (date: Date | string) => {
    const d = new Date(date);
    return {
      day: d.toLocaleDateString('id-ID', { day: 'numeric' }),
      month: d.toLocaleDateString('id-ID', { month: 'short' }),
      time: d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
    };
  };

  /**
   * Get Wedding Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "px-5 text-white text-xs";

    switch (status) {
      case 'finished':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'canceled':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
    }
  };

  return (
    <Card className="flex flex-col justify-between truncate">
      <div>
        {/* Card Header */}
        <CardHeader className="flex flex-col md:flex-row justify-between items-start md:items-center pb-2">
          {/* Title & Description Section */}
          <div>
            <CardTitle className="text-lg flex items-center gap-2">
              <CalendarClock className="size-5 text-primary" />
              Upcoming Activities
            </CardTitle>
            <CardDescription>Rangkaian agenda dan event pernikahan terdekat</CardDescription>
          </div>
          {/* Quick Event Navigation */}
          <Button variant="ghost" size="sm" asChild>
            <Link href={eventRouteUrl} className="gap-1 text-xs text-primary">
              Lihat Jadwal
              <ArrowUpRight className="size-3.5" />
            </Link>
          </Button>
        </CardHeader>
        {/* Card Content */}
        <CardContent className="space-y-3">
          {/* Empty State */}
          {upcomingEvents.length === 0 ? (
            <div className="flex flex-col items-center justify-center py-8 text-center text-muted-foreground">
              <CalendarDays className="size-8 stroke-1 text-muted-foreground/60 mb-2" />
              <p className="text-sm font-medium">Belum ada agenda mendatang</p>
              <p className="text-xs text-muted-foreground">Tambahkan event baru di menu Acara.</p>
            </div>
          ) : (
            <>
              {/* Upcoming Activity List */}
              <div className="space-y-2.5">
                {upcomingEvents.map((event) => {
                  const dateInfo = formatDate(event.start_at);
                  const endDateInfo = formatDate(event.end_at);

                  return (
                    <div
                      key={event.event_id}
                      className="flex flex-wrap items-center gap-3.5 rounded-lg border p-3 hover:bg-muted/40 transition-colors truncate"
                    >
                      {/* Date Block */}
                      <div className="flex flex-col items-center justify-center rounded-md bg-primary/10 text-primary px-3 py-1.5 min-w-12.5 shrink-0">
                        <span className="text-base font-bold leading-none">{dateInfo.day}</span>
                        <span className="text-[10px] font-semibold uppercase leading-tight">{dateInfo.month}</span>
                      </div>
                      {/* Event Detail */}
                      <div className="min-w-0 flex-1">
                        {/* Title & Status */}
                        <div className="flex items-center justify-between gap-2">
                          <h4 className="font-semibold text-sm text-foreground truncate">
                            {event.title}
                          </h4>
                          {getStatusBadge(event.status)}
                        </div>
                        {/* Time & Location */}
                        <div className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                          <span className="flex items-center gap-1">
                            <Clock className="size-3 text-muted-foreground" />
                            {dateInfo.time} - {endDateInfo.time}
                          </span>
                          {event.location && (
                            <span className="flex items-center gap-1 truncate max-w-37.5">
                              <MapPin className="size-3 text-muted-foreground" />
                              {event.location}
                            </span>
                          )}
                        </div>
                      </div>
                    </div>
                  );
                })}
              </div>
            </>
          )}
        </CardContent>
      </div>
    </Card>
  );
}