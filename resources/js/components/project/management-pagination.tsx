import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from?: number | null;
    to?: number | null;
};

export function ManagementPagination({
    meta,
    unit,
    label,
    onPage,
    busy = false,
    pageSizeControl,
    pageLinks,
}: {
    meta: PaginationMeta;
    unit: string;
    label: string;
    onPage: (page: number) => void;
    busy?: boolean;
    pageSizeControl?: ReactNode;
    pageLinks?: ReactNode;
}) {
    const offset = (meta.current_page - 1) * meta.per_page;
    const from = meta.from ?? offset + 1;
    const to = meta.to ?? Math.min(offset + meta.per_page, meta.total);
    const range = from <= to ? `${from}–${to} dari ${meta.total}` : `0 dari ${meta.total}`;

    return (
        <nav aria-label={label} className="flex flex-wrap items-center justify-between gap-3">
            <span className="text-muted-foreground text-sm" role="status">
                Menampilkan {range} {unit}{busy ? ' · memuat…' : ''}
            </span>
            <div className="flex flex-wrap items-center gap-2">
                {pageSizeControl}
                <Button type="button" variant="outline" size="sm" disabled={busy || meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
                    Sebelumnya
                </Button>
                {pageLinks ?? (
                    <span aria-current="page" className="text-sm">
                        Halaman {meta.current_page} dari {meta.last_page}
                    </span>
                )}
                <Button type="button" variant="outline" size="sm" disabled={busy || meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
                    Berikutnya
                </Button>
            </div>
        </nav>
    );
}
