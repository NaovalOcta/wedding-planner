import { Link } from '@inertiajs/react';
import { ArrowUpRight, DollarSign } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import type { BudgetSummary, CardState } from './dashboard-view';

function rupiah(value: string | null): string {
    if (value === null) return 'Tidak tersedia';
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(value);
    if (!match) return value;
    return `${match[1]}Rp ${match[2].replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${match[3] ? `,${match[3]}` : ''}`;
}
function gaugeValue(value: string | null): number | null {
    if (value === null || ! /^\d+(?:\.\d+)?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    const normalized = whole.replace(/^0+/, '') || '0';
    if (normalized.length > 3 || (normalized.length === 3 && normalized > '100') || (normalized === '100' && /[1-9]/.test(fraction))) return 100;
    return Number(value);
}
export default function BudgetSummaryCard({ state, href }: { state: CardState<BudgetSummary>; href: string | null }) {
    const rawProgress = state.state === 'ready' ? state.data.paymentPercent : null;
    const progress = gaugeValue(rawProgress);
    return <Card className="min-w-0"><CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2"><div><CardTitle className="flex items-center gap-2 text-lg"><DollarSign aria-hidden="true" className="size-5 text-primary" />Budget Summary</CardTitle><CardDescription>Ringkasan anggaran pernikahan</CardDescription></div>{href && <Button variant="ghost" size="sm" asChild><Link href={href}>Budget <ArrowUpRight aria-hidden="true" className="size-4" /></Link></Button>}</CardHeader><CardContent>{state.state !== 'ready' ? <p className="text-sm text-muted-foreground">{state.state === 'empty' ? 'Belum ada anggaran.' : 'Data ringkasan belum tersedia.'}</p> : <div className="space-y-5"><div className="grid grid-cols-1 gap-2 sm:grid-cols-2">{[['Estimasi', state.data.estimate], ['Pengeluaran', state.data.actualExpense], ['Sisa Anggaran', state.data.remainingBudget], ['Dibayar', state.data.totalPaid], ['Sisa Pembayaran', state.data.remainingPayment]].map(([label, value]) => <div className="min-w-0 rounded-lg border bg-muted/30 p-3" key={label}><span className="block text-xs text-muted-foreground">{label}</span><strong className="break-words">{rupiah(value)}</strong></div>)}</div>{state.data.overBudget && <p className="text-sm font-medium text-destructive">Anggaran terlampaui</p>}{!state.data.paymentDataComplete && <p className="text-sm text-muted-foreground">Data pembayaran belum lengkap · Dibayar diketahui: {rupiah(state.data.knownPaid)} · {state.data.unknownPaymentExpenses} pengeluaran belum diketahui</p>}<p className="text-sm">Progres pembayaran: {state.data.paymentPercent === null ? 'Tidak tersedia' : `${state.data.paymentPercent}%`}</p>{progress !== null && Number.isFinite(progress) && progress >= 0 && <progress className="h-2 w-full accent-primary" aria-label="Progres pembayaran" value={Math.min(progress, 100)} max={100} />}<div><h3 className="text-sm font-semibold">Estimasi Anggaran Terbesar</h3><ul className="space-y-2">{state.data.categories.map(category => <li className="flex flex-wrap justify-between gap-2 text-sm" key={category.key}><span className="break-words">{category.name}</span><span>{rupiah(category.estimate)}</span></li>)}</ul></div></div>}</CardContent></Card>;
}
