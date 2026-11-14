import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@/components/ui/select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useState } from 'react';
import RsvpTable from '@/components/project/rsvp/table';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import RsvpForm from '@/components/project/rsvp/rsvp-form';
import type { RsvpManagementRow } from '@/types/project/rsvp';

export type RsvpManagementPageProps = {
  weddingId: string;
  planningCycleVersion: string;
  indexUrl: string;
  guestRouteTemplates: Record<'override', string>;
  rsvps: {
    data: RsvpManagementRow[];
    total: number;
    current_page: number;
    per_page: number;
    last_page: number;
  };
  filters?: Record<string, string | number | null>;
};

const STATE_OPTIONS: { value: string; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'hadir', label: 'Hadir' },
  { value: 'tidak_hadir', label: 'Tidak Hadir' },
  { value: 'pending', label: 'Menunggu Konfirmasi' },
];

const SORT_OPTIONS: { value: string; label: string }[] = [
  { value: 'all', label: 'Default' },
  { value: 'name_asc', label: 'Name (A - Z)' },
  { value: 'name_desc', label: 'Name (Z - A)' },
  { value: 'newest', label: 'Date (Newest)' },
  { value: 'oldest', label: 'Date (Oldest)' },
];

export default function ManageRSVP({
  weddingId,
  planningCycleVersion,
  indexUrl,
  guestRouteTemplates,
  rsvps,
  filters = {},
}: RsvpManagementPageProps) {
  const { open } = useDrawerForm();
  const [search, setSearch] = useState(typeof filters.search === 'string' ? filters.search : '');
  const [state, setState] = useState(typeof filters.state === 'string' && filters.state !== '' ? filters.state : 'all');
  const [sort, setSort] = useState(
    filters.sort === 'name' && filters.direction === 'asc' ? 'name_asc'
      : filters.sort === 'name' && filters.direction === 'desc' ? 'name_desc'
      : filters.sort === 'created_at' && filters.direction === 'desc' ? 'newest'
      : filters.sort === 'created_at' && filters.direction === 'asc' ? 'oldest'
      : 'all',
  );
  const [processing, setProcessing] = useState(false);

  const visit = (overrides: Record<string, string | number | undefined> = {}): void => {
    const query: Record<string, string | number> = {};
    const searchValue = 'search' in overrides ? String(overrides.search ?? '').trim() : search.trim();
    const stateValue = (overrides.state ?? (state === 'all' ? undefined : state)) as string | undefined;
    const pageValue = overrides.page;

    if (searchValue !== '') {
      query.search = searchValue;
    }
    if (stateValue) {
      query.state = stateValue;
    }
    const [sortField, sortDirection] = sort === 'name_asc' ? ['name', 'asc']
      : sort === 'name_desc' ? ['name', 'desc']
      : sort === 'newest' ? ['created_at', 'desc']
      : sort === 'oldest' ? ['created_at', 'asc']
      : [undefined, undefined];
    if (sortField) {
      query.sort = sortField;
      query.direction = sortDirection;
    }
    if (pageValue) {
      query.page = Number(pageValue);
    }

    router.cancelAll();
    setProcessing(true);
    router.get(indexUrl, query, {
      preserveState: true,
      replace: true,
      onFinish: () => setProcessing(false),
    });
  };

  const handleOverrideRsvp = (rsvp: RsvpManagementRow): void => {
    open({
      title: rsvp.guest_name,
      description: 'Ubah status kehadiran dan jumlah pax untuk tamu ini',
      scopeKey: weddingId,
      render: ({ close }) => (
        <RsvpForm
          close={close}
          rsvp={rsvp}
          overrideTemplate={guestRouteTemplates.override}
          planningCycleVersion={planningCycleVersion}
        />
      ),
    });
  };

  const page = rsvps.current_page;
  const totalPages = rsvps.last_page;

  return (
    <>
      <Head title="Manage RSVP" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">RSVP Management</h1>
            <p className="text-muted-foreground">Kelola RSVP pernikahan dibawah ini</p>
          </div>
        </div>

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
              placeholder="Cari RSVP yang anda inginkan..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
            {/* RSVP Filter */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-start">
              <Select name="filter" value={state} onValueChange={(value) => setState(value)}>
                <SelectTrigger className="w-full px-4 py-2 gap-5 flex justify-between items-center capitalize text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Filter berdasarkan status kehadiran">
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
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Urutkan RSVP">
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
        <RsvpTable
          rsvps={rsvps.data}
          actions={{ onOverride: handleOverrideRsvp }}
        />

        {/* Pagination */}
        <div className="gap-3 flex flex-wrap items-center justify-between">
          <p className="text-sm text-muted-foreground">
            {rsvps.total === 0
              ? 'Tidak ada respons RSVP'
              : `Menampilkan halaman ${page} dari ${totalPages} · ${rsvps.total} respons`}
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
