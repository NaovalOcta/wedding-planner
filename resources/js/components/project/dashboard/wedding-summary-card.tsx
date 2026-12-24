import { Calendar, Heart, MapPin, Users } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import type { CardState, WeddingSummary } from './dashboard-view';

export default function WeddingSummaryCard({ state }: { state: CardState<WeddingSummary> }) {
    return <Card className="relative min-w-0 overflow-hidden border-2 border-border bg-white"><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Heart aria-hidden="true" className="size-5 text-primary" />Wedding Summary</CardTitle></CardHeader><CardContent>
        {state.state !== 'ready' ? <p className="text-sm text-muted-foreground">{state.state === 'empty' ? 'Belum ada ringkasan pernikahan.' : 'Data ringkasan belum tersedia.'}</p> : <div className="flex flex-col justify-between gap-6 lg:flex-row lg:items-center"><div className="min-w-0 space-y-3"><Badge>{state.data.statusLabel}</Badge><h2 className="break-words text-2xl font-bold sm:text-3xl">{state.data.name}</h2>{state.data.description && <p className="text-sm text-muted-foreground">{state.data.description}</p>}<div className="flex flex-wrap gap-4 text-sm text-muted-foreground">{state.data.dateLabel && <span className="flex items-center gap-1"><Calendar aria-hidden="true" className="size-4 text-primary" />{state.data.dateLabel}</span>}{state.data.venueLabel && <span className="flex items-center gap-1"><MapPin aria-hidden="true" className="size-4 text-primary" />{state.data.venueLabel}</span>}{state.data.estimateLabel && <span className="flex items-center gap-1"><Users aria-hidden="true" className="size-4 text-primary" />{state.data.estimateLabel}</span>}</div></div>{state.data.countdownLabel && <div className="rounded-xl border bg-primary/5 p-5 text-center font-semibold text-primary">{state.data.countdownLabel}</div>}</div>}
    </CardContent></Card>;
}
