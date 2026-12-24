import { Link } from '@inertiajs/react';
import { ArrowUpRight, ListTodo } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import type { CardState, PlanningSummary } from './dashboard-view';

export default function PlanningProgressCard({ state, href }: { state: CardState<PlanningSummary>; href: string | null }) {
    const percent = state.state === 'ready' ? state.data.progressPercent : null;
    return <Card className="min-w-0"><CardHeader className="flex flex-row flex-wrap items-start justify-between gap-2"><div><CardTitle className="flex items-center gap-2 text-lg"><ListTodo aria-hidden="true" className="size-5 text-primary" />Planning Progress</CardTitle><CardDescription>Ringkasan progres perencanaan</CardDescription></div>{href && <Button variant="ghost" size="sm" asChild><Link href={href}>Checklist <ArrowUpRight aria-hidden="true" className="size-4" /></Link></Button>}</CardHeader><CardContent>{state.state !== 'ready' ? <p className="text-sm text-muted-foreground">{state.state === 'empty' ? 'Belum ada tugas yang memenuhi syarat · 0%' : 'Data ringkasan belum tersedia.'}</p> : <div className="space-y-3"><div className="flex flex-wrap justify-between gap-2 text-sm"><span>{state.data.completedTasks} dari {state.data.eligibleTasks} tugas selesai</span><strong>{percent === null ? 'Tidak tersedia' : `${percent}%`}</strong></div>{percent !== null && Number.isFinite(percent) && percent >= 0 && percent <= 100 && <progress className="h-2 w-full accent-primary" value={percent} max={100} aria-label="Progres perencanaan" />}</div>}</CardContent></Card>;
}
