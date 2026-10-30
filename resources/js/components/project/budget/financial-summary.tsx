import { formatIdr } from '@/lib/budget-management';
import type { MoneyString } from '@/types/project/budget';

export default function FinancialSummary({
    estimated,
    expense,
    remaining,
    overBudget,
    currency,
}: {
    estimated: MoneyString;
    expense: MoneyString;
    remaining: MoneyString;
    overBudget: boolean;
    currency: 'idr';
}) {
    return (
        <section
            aria-label={`Ringkasan Budget ${currency.toUpperCase()}`}
            className="border-border bg-card grid gap-5 rounded-xl border p-5 shadow-sm sm:grid-cols-3"
        >
            {(
                [
                    ['Total Estimasi', estimated],
                    ['Total Pengeluaran', expense],
                    ['Sisa Budget', remaining],
                ] as const
            ).map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <p className="text-muted-foreground text-xs font-medium">
                        {label}
                    </p>
                    <p
                        className={`mt-2 text-xl font-bold wrap-anywhere ${label === 'Sisa Budget' && overBudget ? 'text-destructive' : ''}`}
                    >
                        {formatIdr(value)}
                    </p>
                </div>
            ))}
            {overBudget && (
                <p className="text-destructive text-sm sm:col-span-3">
                    Pengeluaran melebihi estimasi Budget.
                </p>
            )}
        </section>
    );
}
