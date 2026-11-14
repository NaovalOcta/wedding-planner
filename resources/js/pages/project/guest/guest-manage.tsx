import { Head, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@/components/ui/select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useEffect, useState } from 'react';
import GuestTable from '@/components/project/guest/table';
import GuestAnalytics from './component/guest-analytic';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import GuestForm from '@/components/project/guest/guest-form';
import RemoveGuestForm from '@/components/project/guest/remove-guest-form';
import BulkRemoveForm from '@/components/project/guest/bulk-remove-form';
import { Trash2Icon } from 'lucide-react';
import type { GuestManagementRow } from '@/types/project/guest';
import { guestRoute } from '@/lib/guest-route';

export type GuestManagementPageProps = {
  weddingId: string;
  planningCycleVersion: string;
  guestRouteTemplates: Record<
    | 'index'
    | 'rsvpSettings'
    | 'show'
    | 'name'
    | 'override'
    | 'preview'
    | 'remove'
    | 'restore'
    | 'reissue',
    string
  >;
  removalReasons: Record<string, { label: string; message: string }>;
  bulkRemoveTemplate: string;
  exportUrls: { csv: string; pdf: string };
  guests: {
    data: GuestManagementRow[];
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
  };
  statistics: Record<string, number | boolean | null> & {
    relationship_counts?: Record<string, number>;
  };
  permissions: {
    manage: boolean;
    capabilities: {
      view: boolean;
      updateSettings: boolean;
      copyLink: boolean;
      regenerateLink: boolean;
      bulkRemove: boolean;
      export: boolean;
    };
  };
  settings: {
    max_pax_per_rsvp: number;
    rsvp_deadline_days_before: number;
    /** 0 means unlimited capacity. */
    capacity: number;
  };
  filters?: Record<string, string | number | null>;
};

const STATE_OPTIONS: { value: string; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'active', label: 'Aktif' },
  { value: 'hadir', label: 'Hadir' },
  { value: 'tidak_hadir', label: 'Tidak Hadir' },
  { value: 'without_rsvp', label: 'Belum RSVP' },
  { value: 'pending', label: 'Menunggu Konfirmasi' },
  { value: 'removed', label: 'Dihapus' },
];

const SORT_OPTIONS: { value: string; label: string }[] = [
  { value: 'all', label: 'Default' },
  { value: 'name_asc', label: 'Name (A - Z)' },
  { value: 'name_desc', label: 'Name (Z - A)' },
  { value: 'newest', label: 'Date (Newest)' },
  { value: 'oldest', label: 'Date (Oldest)' },
];

export default function ManageGuest({
  weddingId,
  planningCycleVersion,
  guestRouteTemplates,
  removalReasons,
  bulkRemoveTemplate,
  exportUrls,
  guests,
  statistics,
  permissions,
  filters = {},
}: GuestManagementPageProps) {
  const { open } = useDrawerForm();
  const sharedErrors = Object.values(
    (usePage().props as { errors?: Record<string, string> }).errors ?? {},
  );
  const [search, setSearch] = useState(typeof filters.search === 'string' ? filters.search : '');
  const [state, setState] = useState(typeof filters.state === 'string' && filters.state !== '' ? filters.state : 'all');
  const [sort, setSort] = useState(
    filters.sort === 'name' && filters.direction === 'asc' ? 'name_asc'
      : filters.sort === 'name' && filters.direction === 'desc' ? 'name_desc'
      : filters.sort === 'created_at' && filters.direction === 'desc' ? 'newest'
      : filters.sort === 'created_at' && filters.direction === 'asc' ? 'oldest'
      : 'all',
  );
  const [selectedIds, setSelectedIds] = useState<string[]>([]);
  const [processing, setProcessing] = useState(false);

  // Selection must not survive a wedding, cycle, filter or query change.
  const filterKey = JSON.stringify({ weddingId, planningCycleVersion, search: filters.search ?? null, state: filters.state ?? null, sort: filters.sort ?? null, direction: filters.direction ?? null });
  useEffect(() => {
    setSelectedIds([]);
  }, [filterKey]);
  // Drop selections that no longer exist in the visible page.
  useEffect(() => {
    setSelectedIds((previous) => {
      const visible = new Set(guests.data.map((guest) => guest.id));
      const next = previous.filter((id) => visible.has(id));
      return next.length === previous.length ? previous : next;
    });
  }, [guests.data]);

  const visit = (overrides: Record<string, string | number | undefined> = {}): void => {
    const query: Record<string, string | number> = {};
    const searchValue = 'search' in overrides ? String(overrides.search ?? '').trim() : search.trim();
    const stateValue = (overrides.state ?? (state === 'all' ? undefined : state)) as string | undefined;
    const sortValue = overrides.sort ?? (sort === 'all' ? undefined : sort);
    const directionValue = overrides.direction;
    const pageValue = overrides.page;

    if (searchValue !== '') {
      query.search = searchValue;
    }
    if (stateValue) {
      query.state = stateValue;
    }
    const [sortField, sortDirection] = sortValue === 'name_asc' ? ['name', 'asc']
      : sortValue === 'name_desc' ? ['name', 'desc']
      : sortValue === 'newest' ? ['created_at', 'desc']
      : sortValue === 'oldest' ? ['created_at', 'asc']
      : [undefined, undefined];
    if (sortField) {
      query.sort = sortField as string;
      query.direction = (sortDirection ?? 'asc') as string;
    }
    if (directionValue) {
      query.direction = String(directionValue);
    }
    if (pageValue) {
      query.page = Number(pageValue);
    }

    router.cancelAll();
    setProcessing(true);
    router.get(guestRouteTemplates.index, query, {
      preserveState: true,
      replace: true,
      onFinish: () => setProcessing(false),
    });
  };

  const toggleSelect = (id: string): void => {
    setSelectedIds((previous) =>
      previous.includes(id)
        ? previous.filter((existing) => existing !== id)
        : [...previous, id],
    );
  };
  const toggleAll = (checked: boolean): void => {
    setSelectedIds(checked ? guests.data.map((guest) => guest.id) : []);
  };

  const handleEditGuest = (guest: GuestManagementRow): void => {
    open({
      title: guest.name,
      description: 'Silahkan isi dan ubah data dibawah ini untuk mengubah data Guest',
      scopeKey: weddingId,
      render: ({ close }) => (
        <GuestForm
          close={close}
          guest={guest}
          nameTemplate={guestRouteTemplates.name}
          planningCycleVersion={planningCycleVersion}
        />
      ),
    });
  };
  const handleRemoveGuest = (guest: GuestManagementRow): void => {
    open({
      title: `Hapus ${guest.name}`,
      description: 'Tindakan ini memindahkan Guest keluar dari daftar aktif.',
      scopeKey: weddingId,
      render: ({ close }) => (
        <RemoveGuestForm
          close={close}
          guest={guest}
          previewTemplate={guestRouteTemplates.preview}
          removeTemplate={guestRouteTemplates.remove}
          planningCycleVersion={planningCycleVersion}
          removalReasons={removalReasons}
        />
      ),
    });
  };
  const handleRestoreGuest = (guest: GuestManagementRow): void => {
    if (window.confirm(`Kembalikan ${guest.name} ke daftar aktif?`)) {
      router.post(guestRoute(guestRouteTemplates.restore, guest.id), { expected_cycle: planningCycleVersion });
    }
  };
  const handleReissueGuest = (guest: GuestManagementRow): void => {
    if (window.confirm(`Terbitkan ulang grant konfirmasi untuk ${guest.name}?`)) {
      router.post(guestRoute(guestRouteTemplates.reissue, guest.id), { expected_cycle: planningCycleVersion });
    }
  };

  const canBulkRemove = permissions.capabilities.bulkRemove;
  const canExport = permissions.capabilities.export;
  const exportQuery = (): string => {
    const query = new URLSearchParams();
    if (search.trim() !== '') {
      query.set('search', search.trim());
    }
    if (state !== 'all') {
      query.set('state', state);
    }
    const [sortField, sortDirection] = sort === 'name_asc' ? ['name', 'asc']
      : sort === 'name_desc' ? ['name', 'desc']
      : sort === 'newest' ? ['created_at', 'desc']
      : sort === 'oldest' ? ['created_at', 'asc']
      : [undefined, undefined];
    if (sortField) {
      query.set('sort', sortField);
      query.set('direction', sortDirection as string);
    }

    return query.toString();
  };
  const exportHref = (format: 'csv' | 'pdf'): string => {
    const suffix = exportQuery();

    return suffix === '' ? exportUrls[format] : `${exportUrls[format]}?${suffix}`;
  };
  const selectedGuests = guests.data.filter((guest) => selectedIds.includes(guest.id));
  const handleBulkRemove = (): void => {
    open({
      title: `Hapus ${selectedGuests.length} Guest`,
      description: 'Tindakan ini memindahkan semua Guest terpilih keluar dari daftar aktif.',
      scopeKey: weddingId,
      render: ({ close }) => (
        <BulkRemoveForm
          close={close}
          guests={selectedGuests}
          bulkRemoveTemplate={bulkRemoveTemplate}
          planningCycleVersion={planningCycleVersion}
          removalReasons={removalReasons}
          onComplete={() => setSelectedIds([])}
        />
      ),
    });
  };

  const page = guests.current_page;
  const totalPages = guests.last_page;

  return (
    <>
      <Head title="Manage Guest" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Guest Management</h1>
            <p className="text-muted-foreground">Kelola Guest pernikahan dibawah ini</p>
          </div>
          {canExport && (
            <div className="gap-2 flex flex-wrap items-center justify-center">
              <Button variant="outline" asChild>
                <a href={exportHref('csv')}>
                  <div className="flex flex-col sm:flex-row items-center">
                    <i className="fa-solid fa-file-csv mr-2" aria-hidden="true"></i>
                    <p>Export CSV</p>
                  </div>
                </a>
              </Button>
              <Button variant="outline" asChild>
                <a href={exportHref('pdf')}>
                  <div className="flex flex-col sm:flex-row items-center">
                    <i className="fa-solid fa-file-pdf mr-2" aria-hidden="true"></i>
                    <p>Export PDF</p>
                  </div>
                </a>
              </Button>
            </div>
          )}
        </div>

        {sharedErrors.length > 0 && (
          <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            {sharedErrors.join(' ')}
          </div>
        )}

        {/* Guest Analytics Section */}
        <GuestAnalytics statistics={statistics} />
        {/** Search Section */}
        <form
          className="w-full gap-5 flex flex-col 2xl:flex-row justify-between"
          onSubmit={(e) => {
            e.preventDefault();
            visit();
          }}
        >
          {/* Search Bar */}
          <div className="w-full 2xl:max-w-md">
            <SearchBar
              id="search_bar"
              name="search_bar"
              placeholder="Cari Guest yang anda inginkan..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
            {/* Guest Filter */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-start">
              <Select name="filter" value={state} onValueChange={(value) => setState(value)}>
                <SelectTrigger className="w-full px-4 py-2 gap-5 flex justify-between items-center capitalize text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Filter berdasarkan status">
                  <SelectValue placeholder="Filter By" />
                  <Filter className="size-4.5" />
                </SelectTrigger>
                <SelectContent className="capitalize">
                  {STATE_OPTIONS.map((option) => (
                    <SelectItem key={option.value} value={option.value} className="cursor-pointer">
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-center ">
              <Select name="sorting_status" value={sort} onValueChange={(value) => setSort(value)}>
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Urutkan Guest">
                  <div className="gap-5 flex justify-between items-center">
                    <SelectValue placeholder="Sort By" />
                    <ArrowUpDown className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  {SORT_OPTIONS.map((option) => (
                    <SelectItem key={option.value} value={option.value} className="cursor-pointer">
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <Button type="submit" disabled={processing}>
              {processing ? 'Memuat…' : 'Cari'}
            </Button>
          </div>
        </form>

        {/* Main Content Section */}
        <GuestTable
          guests={guests.data}
          selectedIds={selectedIds}
          onToggle={toggleSelect}
          onToggleAll={toggleAll}
          showTemplate={guestRouteTemplates.show}
          actions={{
            onEdit: handleEditGuest,
            onRemove: handleRemoveGuest,
            onRestore: handleRestoreGuest,
            onReissue: handleReissueGuest,
          }}
        />

        {/* Bulk Remove Toolbar */}
        {canBulkRemove && selectedIds.length > 0 && (
          <div className="fixed inset-x-0 -bottom-2 flex justify-center z-50">
            <div className="w-auto p-2 gap-3 flex items-center justify-center bg-primary rounded-md border-2 border-border">
              <Button
                variant="outline"
                size="sm"
                onClick={handleBulkRemove}
                aria-label={`Hapus ${selectedGuests.length} Guest terpilih`}
              >
                <Trash2Icon className="size-4 mr-2" aria-hidden="true" />
                Hapus {selectedGuests.length} Guest terpilih
              </Button>
              <Button
                variant="outline"
                size="sm"
                onClick={() => setSelectedIds([])}
              >
                Batal pilih
              </Button>
            </div>
          </div>
        )}

        {/* Pagination */}
        <div className="gap-3 flex flex-wrap items-center justify-between">
          <p className="text-sm text-muted-foreground">
            {guests.total === 0
              ? 'Tidak ada tamu'
              : `Menampilkan halaman ${page} dari ${totalPages} · ${guests.total} tamu`}
          </p>
          <div className="gap-2 flex items-center">
            <Button
              variant="outline"
              size="sm"
              disabled={page <= 1 || processing}
              onClick={() => visit({ page: page - 1 })}
            >
              Sebelumnya
            </Button>
            <Button
              variant="outline"
              size="sm"
              disabled={page >= totalPages || processing}
              onClick={() => visit({ page: page + 1 })}
            >
              Berikutnya
            </Button>
          </div>
        </div>
      </div>
    </>
  );
}
