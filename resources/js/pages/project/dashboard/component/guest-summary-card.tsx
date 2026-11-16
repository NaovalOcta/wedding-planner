import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Users, UserCheck, UserX, Clock, ArrowUpRight, Heart, Briefcase, Building2 } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { GuestItem } from '@/types/project/guest';
import { RsvpItem } from '@/types/project/rsvp';

type GuestSummaryCardProps = {
  guests: GuestItem[];
  rsvps: RsvpItem[];
  guestRouteUrl: string;
  rsvpRouteUrl: string;
}

export default function GuestSummaryCard({
  guests,
  rsvps,
  guestRouteUrl,
  rsvpRouteUrl,
}: GuestSummaryCardProps) {
  /**
   * Calculate stats for the card based on guests and rsvps data    
   */
  const stats = useMemo(() => {
    const activeGuests = guests.filter(
      (g) => !g.removed_at
    );
    const totalGuests = activeGuests.length;
    const confirmed = rsvps.filter(
      (r) => r.attendance_status === 'confirmed'
    ).length;
    const unable = rsvps.filter(
      (r) => r.attendance_status === 'unable to attend'
    ).length;
    const pending = Math.max(
      0,
      totalGuests - (confirmed + unable)
    );
    const totalPaxConfirmed = rsvps
      .filter((r) => r.attendance_status === 'confirmed')
      .reduce((acc, r) => acc + (r.pax_confirmed || 1), 0
      );
    const confirmationRate = totalGuests > 0
      ? Math.round((confirmed / totalGuests) * 100)
      : 0;

    return { totalGuests, confirmed, unable, pending, totalPaxConfirmed, confirmationRate };
  }, [guests, rsvps]);

  return (
    <Card className="flex flex-col justify-between truncate">
      <div>
        {/* Card Header */}
        <CardHeader className="flex flex-col md:flex-row justify-between items-start md:items-center pb-2">
          <div>
            <CardTitle className="flex flex-wrap justify-start items-center text-lg gap-2">
              <Users className="size-5 text-primary" />
              Guest & RSVP Summary
            </CardTitle>
            <CardDescription>Status daftar tamu dan konfirmasi kehadiran</CardDescription>
          </div>
          <div className="flex items-center gap-1">
            <Button variant="ghost" size="sm" asChild>
              <Link href={guestRouteUrl} className="gap-1 text-xs text-primary">
                Tamu
                <ArrowUpRight className="size-3.5" />
              </Link>
            </Button>
          </div>
        </CardHeader>
        {/* Card Content */}
        <CardContent className="space-y-5">
          {/* Total Guest, Present, Not Present, Pending Section */}
          <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2 text-center">
            <div className="rounded-lg border bg-muted/30 p-2.5 truncate">
              <span className="text-[11px] text-muted-foreground block font-medium">Total Tamu</span>
              <span className="text-lg font-bold text-foreground">{stats.totalGuests}</span>
            </div>
            <div className="rounded-lg border bg-emerald-500/10 border-emerald-500/20 p-2.5 truncate">
              <span className="text-[11px] text-emerald-600 dark:text-emerald-400 block font-medium">Hadir</span>
              <span className="text-lg font-bold text-emerald-600 dark:text-emerald-400">{stats.confirmed}</span>
            </div>
            <div className="rounded-lg border bg-rose-500/10 border-rose-500/20 p-2.5 truncate">
              <span className="text-[11px] text-rose-600 dark:text-rose-400 block font-medium">Tidak Hadir</span>
              <span className="text-lg font-bold text-rose-600 dark:text-rose-400">{stats.unable}</span>
            </div>
            <div className="rounded-lg border bg-amber-500/10 border-amber-500/20 p-2.5 truncate">
              <span className="text-[11px] text-amber-600 dark:text-amber-400 block font-medium">Pending</span>
              <span className="text-lg font-bold text-amber-600 dark:text-amber-400">{stats.pending}</span>
            </div>
          </div>
          {/* Pax Estimation & Confirmation Progress */}
          <div className="space-y-2">
            {/* Pax Estimation */}
            <div className="gap-2 flex flex-wrap items-center justify-between text-xs">
              <span className="text-muted-foreground">Total Estimasi Tamu yang Hadir:</span>
              <span className="font-bold text-foreground text-sm">{stats.totalPaxConfirmed} Orang</span>
            </div>
            {/* RSVP Visual Bar */}
            <div className="h-2.5 w-full overflow-hidden rounded-full bg-secondary flex">
              {stats.totalGuests > 0 && (
                <>
                  <div
                    style={{ width: `${(stats.confirmed / stats.totalGuests) * 100}%` }}
                    className="bg-emerald-500 transition-all duration-300"
                    title={`Hadir: ${stats.confirmed}`}
                  />
                  <div
                    style={{ width: `${(stats.unable / stats.totalGuests) * 100}%` }}
                    className="bg-rose-500 transition-all duration-300"
                    title={`Tidak Hadir: ${stats.unable}`}
                  />
                  <div
                    style={{ width: `${(stats.pending / stats.totalGuests) * 100}%` }}
                    className="bg-amber-400 transition-all duration-300"
                    title={`Pending: ${stats.pending}`}
                  />
                </>
              )}
            </div>
            {/* Confirmation Rate & Detail RSVP Section */}
            <div className="gap-2 flex flex-wrap justify-between items-center text-[11px] text-muted-foreground pt-1">
              <span>Tingkat Konfirmasi Hadir: <strong>{stats.confirmationRate}%</strong></span>
              <Link href={rsvpRouteUrl} className="text-primary hover:underline flex items-center gap-0.5">
                Detail RSVP <ArrowUpRight className="size-3" />
              </Link>
            </div>
          </div>
        </CardContent>
      </div>
    </Card>
  );
}