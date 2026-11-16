import React, { ReactNode, useMemo } from 'react';
import { Users, UserCheck, Heart, Briefcase, HelpCircle, Building2 } from 'lucide-react';
import { GuestArrayProps, guestRelationship } from '@/types/project/guest'; // atau lokasi file guestRelationship Anda

/** Configuration map for guest relationship, mapping each relationship type to its corresponding color, background color, and icon.
 * 
 * @property {string} label - The label for the relationship type.
 * @property {string} color - The background color class for the icon.
 * @property {string} bgColor - The text and icon color class.
 * @property {React.ReactNode} icon - The icon component to display for the relationship type.
 * 
 */
const relationshipConfig: Record<string, {
  label: string;
  color: string;
  bgColor: string;
  icon: React.ReactNode
}> = {
  family: {
    label: 'Family',
    color: 'bg-rose-500',
    bgColor: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    icon: <Heart className="size-4" />,
  },
  friend: {
    label: 'Friend',
    color: 'bg-blue-500',
    bgColor: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
    icon: <Users className="size-4" />,
  },
  coworker: {
    label: 'Coworker',
    color: 'bg-amber-500',
    bgColor: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    icon: <Briefcase className="size-4" />,
  },
  relative: {
    label: 'Relative',
    color: 'bg-emerald-500',
    bgColor: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    icon: <Building2 className="size-4" />,
  },
  acquaintance: {
    label: 'Acquaintance',
    color: 'bg-purple-500',
    bgColor: 'bg-purple-500/10 text-purple-600 dark:text-purple-400',
    icon: <UserCheck className="size-4" />,
  },
  other: {
    label: 'Other',
    color: 'bg-slate-400',
    bgColor: 'bg-slate-500/10 text-slate-600 dark:text-slate-400',
    icon: <HelpCircle className="size-4" />,
  },
};

export default function GuestAnalytics({ guests }: GuestArrayProps) {
  /**
   * Calculate Guest Analytic Data
   */
  const analyticsData = useMemo(() => {
    const total = guests.length;

    const counts = guestRelationship.reduce((acc, rel) => {
      acc[rel] = 0;
      return acc;
    }, {} as Record<string, number>);

    guests.forEach((guest) => {
      if (counts[guest.relationship] !== undefined) {
        counts[guest.relationship] += 1;
      } else {
        counts['other'] = (counts['other'] || 0) + 1;
      }
    });

    return { total, counts };
  }, [guests]);

  /**
   * Render Progess Bar
   */
  const renderProgressBar = (): React.ReactNode => {
    return guestRelationship.map((rel) => {
      const count = analyticsData.counts[rel] || 0;
      const percentage = analyticsData.total > 0 ? (count / analyticsData.total) * 100 : 0;
      const config = relationshipConfig[rel] || relationshipConfig.other;

      if (percentage === 0) return null;

      return (
        <div
          key={rel}
          style={{ width: `${percentage}%` }}
          className={`h-full ${config.color} transition-all duration-300 hover:opacity-85 truncate`}
          title={`${config.label}: ${count} (${percentage.toFixed(1)}%)`}
        />
      );
    });
  };

  /**
   * Render Category Badge
   */
  const renderCategoryBadge = (): React.ReactNode => {
    return guestRelationship.map((rel) => {
      const count = analyticsData.counts[rel] || 0;
      const percentage = analyticsData.total > 0 ? ((count / analyticsData.total) * 100).toFixed(1) : '0';
      const config = relationshipConfig[rel] || relationshipConfig.other;

      return (
        <div
          key={rel}
          className="sm:p-3 rounded-lg border border-border/60 bg-muted/30 hover:bg-muted/60 transition-colors flex flex-col justify-between truncate"
        >
          <div className="flex flex-wrap items-center gap-1.5 mb-2">
            <span className={`p-1 rounded-md ${config.bgColor}`}>{config.icon}</span>
            <span className="text-xs font-medium capitalize text-muted-foreground truncate">
              {config.label}
            </span>
          </div>
          <div className="flex flex-wrap items-center">
            <span className="text-lg font-bold text-foreground">{count}</span>
            <span className="text-[10px] text-muted-foreground ml-1">({percentage}%)</span>
          </div>
        </div>
      );
    })
  }

  return (
    <div className="gap-4 grid grid-cols-1 xl:grid-cols-4 break-all sm:break-normal">
      {/* Total Guest Card */}
      <div className="p-5 gap-5 flex flex-col justify-between rounded-xl border border-border bg-card shadow-sm">
        <div className="space-y-10">
          <div className="flex flex-col md:flex-row items-center justify-center md:justify-between truncate">
            <span className="text-sm font-medium text-muted-foreground">Total Invited Guests</span>
            <div className="p-2.5 rounded-lg bg-primary/10 text-primary">
              <Users className="size-5" />
            </div>
          </div>
          <div className="flex flex-col items-center text-center truncate">
            <h2 className="text-5xl font-bold text-foreground">{analyticsData.total}</h2>
            <p className="mt-1 text-sm text-muted-foreground">Tamu tercatat</p>
          </div>
        </div>
        <div className="mt-4 pt-3 border-t border-border/60 text-xs text-muted-foreground flex flex-col md:flex-row justify-center md:justify-between items-center truncate">
          <span>Kategori Aktif</span>
          <span className="font-semibold text-foreground">{guestRelationship.length} Kelompok</span>
        </div>
      </div>
      {/* Breakdown Distribution Graph / Progress Bar Card */}
      <div className="p-5 space-y-4 xl:col-span-3 rounded-xl border border-border bg-card shadow-sm">
        <div className="gap-2 flex flex-col sm:flex-row sm:items-center justify-between truncate">
          <div>
            <h3 className="text-xl font-semibold text-foreground">Distribusi Relationship Guest</h3>
            <p className="text-sm text-muted-foreground">Perbandingan jumlah tamu berdasarkan hubungan</p>
          </div>
        </div>

        {/* Stacked Progress Bar (Visual Graph) */}
        <div className="w-full h-3 rounded-full bg-muted overflow-hidden flex">
          {renderProgressBar()}
        </div>

        {/* Individual Category Badge Grid */}
        <div className="pt-2 gap-3 grid grid-cols-1 md:grid-cols-3 xl:grid-cols-6 ">
          {renderCategoryBadge()}
        </div>
      </div>
    </div>
  );
}