import React, { useMemo } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Calendar, Clock, Heart, MapPin, Users, Sparkles } from 'lucide-react';
import { WeddingProjectItem } from '@/types/wedding-projects';

interface WeddingSummaryCardProps {
  project: WeddingProjectItem;
}

export default function WeddingSummaryCard({ project }: WeddingSummaryCardProps) {
  /**
   * Calculate countdown to wedding datekahan
   */
  const daysRemaining = useMemo(() => {
    if (!project.wedding_date) return null;
    const target = new Date(project.wedding_date);
    if (isNaN(target.getTime())) return null;

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const diffTime = target.getTime() - today.getTime();
    return Math.ceil(diffTime / (1000 * 60 * 60 * 24));
  }, [project.wedding_date]);

  /**
   * Get Wedding Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "px-4 text-white text-sm";

    switch (status) {
      case 'completed':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'canceled':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
    }
  };

  return (
    <Card className="relative overflow-hidden border-2 border-border bg-white">
      {/* Wedding Summary Content */}
      <CardContent className="px-6">
        <div className="gap-6 flex flex-col lg:flex-row lg:items-center lg:justify-between">
          {/* Wedding Info Summary */}
          <div className="gap-3 flex flex-col items-center lg:items-start text-center">
            {/* Wedding Status */}
            <div className="gap-2 flex flex-wrap items-center">
              {getStatusBadge(project.status)}
            </div>
            {/* Name & Description Section */}
            <div>
              <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl flex items-center gap-2">
                {project.wedding_name || 'Wedding Celebration'}
              </h1>
              {project.description && (
                <p className="mt-1 text-sm text-muted-foreground">{project.description}</p>
              )}
            </div>
            {/* Date, Address, City, Venue, Guest Count Section  */}
            <div className="flex flex-wrap justify-center items-center text-center gap-4 text-sm text-muted-foreground">
              <div className="flex flex-wrap justify-center items-center gap-1.5">
                <Calendar className="size-4 text-primary" />
                <span>{project.wedding_date || 'Tanggal belum ditentukan'}</span>
              </div>
              {(project.wedding_address?.venue || project.wedding_address?.city) && (
                <div className="flex flex-wrap justify-center items-center gap-1.5">
                  <MapPin className="size-4 text-primary" />
                  <span>
                    {[project.wedding_address.venue, project.wedding_address.city]
                      .filter(Boolean)
                      .join(', ')}
                  </span>
                </div>
              )}
              {project.wedding_guests !== undefined && (
                <div className="flex flex-wrap justify-center items-center gap-1.5">
                  <Users className="size-4 text-primary" />
                  <span>Target: {project.wedding_guests} Tamu</span>
                </div>
              )}
            </div>
          </div>
          {/* Countdown Widget */}
          {daysRemaining !== null && (
            <div className="flex flex-col items-center justify-center rounded-xl border border-primary/20 bg-background/80 p-4 text-center shadow-xs backdrop-blur-xs truncate">
              <span className="text-xs font-medium uppercase tracking-wider text-muted-foreground flex flex-wrap justify-center items-center gap-3">
                <Clock className="size-3.5 text-primary" />
                Hitung Mundur
              </span>
              <div className="my-1 text-3xl font-extrabold tracking-tight text-primary">
                {daysRemaining > 0 ? daysRemaining : 0}
              </div>
              <span className="text-xs text-muted-foreground font-medium">
                {daysRemaining > 0 ? 'Hari Menuju Acara' : 'Hari Bahagia Tiba'}
              </span>
            </div>
          )}
        </div>
      </CardContent>
    </Card>
  );
}