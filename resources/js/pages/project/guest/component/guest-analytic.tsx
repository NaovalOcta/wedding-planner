import React from 'react';
import { Users, Heart, Briefcase, HelpCircle, UserCheck, Building2 } from 'lucide-react';
import { guestRelationship } from '@/types/project/guest';

type GuestAnalyticsProps = {
  statistics: Record<string, number | boolean | null> & {
    relationship_counts?: Record<string, number>;
  };
};

/** Configuration map for guest relationship, mapping each relationship type to its corresponding color, background color, and icon. */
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

export default function GuestAnalytics({ statistics }: GuestAnalyticsProps) {
  const total = Number(statistics.registered_groups ?? 0);
  const relationshipCounts = statistics.relationship_counts ?? {};
  const countFor = (relationship: string): number => Number(relationshipCounts[relationship] ?? 0);
  const relationshipTotal = guestRelationship.reduce((sum, relationship) => sum + countFor(relationship), 0);

  /**
   * Render Progess Bar
   */
  const renderProgressBar = (): React.ReactNode => {
    if (relationshipTotal === 0) {
      return <div className="h-full w-full bg-muted" />;
    }

    return guestRelationship.map((relationship) => {
      const count = countFor(relationship);
      const percentage = (count / relationshipTotal) * 100;
      const config = relationshipConfig[relationship] || relationshipConfig.other;

      if (percentage === 0) return null;

      return (
        <div
          key={relationship}
          style={{ width: `${percentage}%` }}
          className={`h-full ${config.color} transition-all duration-300 hover:opacity-85`}
          title={`${config.label}: ${count} (${percentage.toFixed(1)}%)`}
        />
      );
    });
  };

  /**
   * Render Category Badge
   */
  const renderCategoryBadge = (): React.ReactNode => {
    return guestRelationship.map((relationship) => {
      const count = countFor(relationship);
      const percentage = relationshipTotal > 0 ? ((count / relationshipTotal) * 100).toFixed(1) : '0.0';
      const config = relationshipConfig[relationship] || relationshipConfig.other;

      return (
        <div
          key={relationship}
          className="border-border/60 bg-muted/30 hover:bg-muted/60 flex min-w-0 flex-col justify-between rounded-lg border p-3 transition-colors"
        >
          <div className="flex flex-wrap items-center gap-1.5 mb-2">
            <span className={`shrink-0 rounded-md p-1 ${config.bgColor}`}>{config.icon}</span>
            <span className="text-muted-foreground min-w-0 text-xs font-medium wrap-anywhere capitalize">
              {config.label}
            </span>
          </div>
          <div className="flex flex-wrap items-center">
            <span className="text-foreground text-lg font-bold wrap-anywhere tabular-nums">{count}</span>
            <span className="text-[10px] text-muted-foreground ml-1">({percentage}%)</span>
          </div>
        </div>
      );
    })
  }

  return (
    <div className="grid min-w-0 grid-cols-1 gap-4 xl:grid-cols-4">
      {/* Total Guest Card */}
      <div className="border-border bg-card flex min-w-0 flex-col justify-between rounded-xl border p-4 shadow-sm sm:p-5">
        <div>
          <div className="flex items-center justify-between gap-2">
            <span className="text-sm font-medium text-muted-foreground">Total Invited Guests</span>
            <div className="bg-primary/10 text-primary shrink-0 rounded-lg p-2.5">
              <Users className="size-5" />
            </div>
          </div>
          <div className="mt-4">
            <h2 className="text-foreground text-3xl font-bold wrap-anywhere tabular-nums">{total}</h2>
            <p className="text-xs text-muted-foreground mt-1">Tamu tercatat</p>
          </div>
        </div>
        <div className="border-border/60 text-muted-foreground mt-4 flex flex-wrap items-center justify-between gap-1 border-t pt-3 text-xs">
          <span>Konfirmasi Hadir</span>
          <span className="font-semibold text-foreground">{Number(statistics.attending_people ?? 0)} orang</span>
        </div>
      </div>

      {/* Breakdown Distribution Graph / Progress Bar Card */}
      <div className="border-border bg-card min-w-0 space-y-4 rounded-xl border p-4 shadow-sm sm:p-5 xl:col-span-3">
        <div className="flex min-w-0 flex-col justify-between gap-2 sm:flex-row sm:items-center">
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
        <div className="grid grid-cols-1 gap-3 pt-2 min-[380px]:grid-cols-2 md:grid-cols-3 2xl:grid-cols-6">
          {renderCategoryBadge()}
        </div>
      </div>
    </div>
  );
}
