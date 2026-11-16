import React, { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { DollarSign, ArrowUpRight, TrendingUp, CheckCircle, Wallet } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { BudgetItem } from '@/types/project/budget';

interface BudgetSummaryCardProps {
  budgets: BudgetItem[];
  budgetRouteUrl: string;
}

export default function BudgetSummaryCard({
  budgets,
  budgetRouteUrl,
}: BudgetSummaryCardProps) {
  // Format mata uang Rupiah
  const formatIDR = (value: number) => {
    return new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: 'IDR',
      maximumFractionDigits: 0,
    }).format(value);
  };

  const totals = useMemo(() => {
    const totalEstimated = budgets.reduce((acc, b) => acc + (b.estimated_amount || 0), 0);
    const totalPaid = budgets.reduce((acc, b) => acc + (b.total_paid || 0), 0);
    const totalRemaining = totalEstimated - totalPaid;
    const paidPercentage = totalEstimated > 0 ? Math.round((totalPaid / totalEstimated) * 100) : 0;

    // Ringkasan per kategori
    const categoryTotals: Record<string, { estimated: number; paid: number }> = {};
    budgets.forEach((b) => {
      const cat = b.category?.name || 'other';
      if (!categoryTotals[cat]) categoryTotals[cat] = { estimated: 0, paid: 0 };
      categoryTotals[cat].estimated += b.estimated_amount || 0;
      categoryTotals[cat].paid += b.total_paid || 0;
    });

    return { totalEstimated, totalPaid, totalRemaining, paidPercentage, categoryTotals };
  }, [budgets]);

  return (
    <Card className="flex flex-col justify-between truncate">
      <div>
        {/* Card Header & Quick Budget Navigation */}
        <CardHeader className="flex flex-col md:flex-row items-start justify-between pb-2">
          {/* Header */}
          <div>
            <CardTitle className="text-lg flex flex-wrap items-center gap-2">
              <Wallet className="size-5 text-primary" />
              Budget Summary
            </CardTitle>
            <CardDescription>Realisasi dan estimasi anggaran keuangan</CardDescription>
          </div>
          {/* Quick Navigation */}
          <Button variant="ghost" size="sm" asChild>
            <Link href={budgetRouteUrl} className="gap-1 text-xs text-primary">
              Kelola
              <ArrowUpRight className="size-3.5" />
            </Link>
          </Button>
        </CardHeader>
        {/* Card Content */}
        <CardContent className="space-y-5">
          {/* Total Estimation, Total Paid, Remaining payment Section  */}
          <div className="grid grid-cols-1 gap-3">
            {/* Total Estimation */}
            <div className="w-full p-3 rounded-lg border bg-muted/30 truncate">
              <span className="text-xs font-medium text-muted-foreground block">
                Total Estimasi
              </span>
              <span className="text-base font-bold text-foreground">
                {formatIDR(totals.totalEstimated)}
              </span>
            </div>
            <div className="w-full gap-3 grid grid-cols-1 md:grid-cols-2">
              {/* Total Paid */}
              <div className="rounded-lg border bg-emerald-500/5 border-emerald-500/20 p-3 truncate">
                <span className="text-xs font-medium text-emerald-600 dark:text-emerald-400 block">
                  Total Terbayar
                </span>
                <span className="text-base font-bold text-emerald-600 dark:text-emerald-400">
                  {formatIDR(totals.totalPaid)}
                </span>
              </div>
              {/* Remaining Payment */}
              <div className="rounded-lg border bg-red-500/5 border-red-500/20 p-3 truncate">
                <span className="text-xs font-medium text-red-500 block">
                  Sisa Pembayaran
                </span>
                <span className="text-base font-bold text-red-500">
                  {formatIDR(totals.totalRemaining)}
                </span>
              </div>
            </div>
          </div>
          {/* Progress Bar */}
          <div className="space-y-2">
            <div className="gap-5 flex flex-wrap items-center justify-between text-xs font-semibold text-muted-foreground">
              <span className="uppercase tracking-wider">Progres Pembayaran</span>
              <span className="text-foreground">{totals.paidPercentage}% Terbayar</span>
            </div>
            <div className="h-2 w-full overflow-hidden rounded-full bg-secondary">
              <div
                className="h-full rounded-full bg-emerald-500 transition-all duration-500"
                style={{ width: `${Math.min(100, totals.paidPercentage)}%` }}
              />
            </div>
          </div>
          {/* Budget Category Summary */}
          <div className="space-y-5">
            <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
              Kategori Pengeluaran
            </span>
            <div className="w-full gap-2 grid grid-cols-1 sm:grid-cols-3 text-xs">
              {Object.entries(totals.categoryTotals).slice(0, 4).map(([category, data]) => (
                <div key={category} className="rounded-md border p-2 bg-background truncate">
                  <div className="font-medium capitalize text-foreground">{category}</div>
                  <div className="text-muted-foreground text-xs">
                    {formatIDR(data.estimated)}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </CardContent>
      </div>
    </Card>
  );
}