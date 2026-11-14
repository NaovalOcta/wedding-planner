export function formatIndonesiaDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export function stateLabel(state: string): string {
    switch (state) {
        case 'active':
            return 'Aktif';
        case 'pending':
            return 'Menunggu Konfirmasi';
        case 'without_rsvp':
            return 'Belum RSVP';
        case 'removed':
            return 'Dihapus';
        case 'requires_review':
            return 'Perlu Ditinjau';
        default:
            return state;
    }
}

export function stateColor(state: string): string {
    switch (state) {
        case 'active':
            return 'bg-emerald-500';
        case 'pending':
            return 'bg-yellow-500';
        case 'without_rsvp':
            return 'bg-slate-400';
        case 'removed':
            return 'bg-red-500';
        case 'requires_review':
            return 'bg-amber-500';
        default:
            return 'bg-slate-400';
    }
}

export function attendanceLabel(status: string): string {
    switch (status) {
        case 'hadir':
            return 'Hadir';
        case 'tidak_hadir':
            return 'Tidak Hadir';
        case 'pending':
            return 'Menunggu Konfirmasi';
        default:
            return status;
    }
}

export function attendanceColor(status: string): string {
    switch (status) {
        case 'hadir':
            return 'bg-emerald-500';
        case 'tidak_hadir':
            return 'bg-red-500';
        case 'pending':
            return 'bg-yellow-500';
        default:
            return 'bg-slate-400';
    }
}
