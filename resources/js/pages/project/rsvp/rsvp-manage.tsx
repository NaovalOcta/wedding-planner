import { Head } from '@inertiajs/react';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@/components/ui/select';
import RsvpTable from '@/components/project/rsvp/table';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import RsvpForm from '@/components/project/rsvp/rsvp-form';
import type { RsvpManagementRow } from '@/types/project/rsvp';

import { useGuestListQuery } from '@/hooks/use-guest-list-query';
import { ManagementPagination } from '@/components/project/management-pagination';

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
  const listing = useGuestListQuery(indexUrl, filters);
  const { state, sort } = listing.applied;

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

  return (
    <>
      <Head title="Manage RSVP" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="flex min-w-0 flex-col items-start justify-between gap-4 text-left lg:flex-row lg:items-center">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">RSVP Management</h1>
            <p className="text-muted-foreground">Kelola RSVP pernikahan dibawah ini</p>
          </div>
        </div>

        {/** Search Section */}
        <div className="flex w-full flex-col justify-between gap-4 2xl:flex-row">
          {/* Search Bar */}
          <div className="flex w-full min-w-0 items-center gap-2 2xl:max-w-md">
            <SearchBar
              id="search_bar"
              name="search_bar"
              placeholder="Cari RSVP yang anda inginkan..."
              aria-label="Cari RSVP"
              maxLength={255}
              value={listing.draft}
              onChange={(e) => listing.updateSearch(e.target.value)}
            />
            {listing.draft && (
              <button type="button" className="text-primary shrink-0 rounded px-2 py-2 text-sm underline" onClick={() => listing.updateSearch('')}>
                Hapus pencarian
              </button>
            )}
          </div>
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
            {/* RSVP Filter */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-start">
              <Select name="filter" value={state} onValueChange={listing.setState}>
                <SelectTrigger className="w-full px-4 py-2 gap-5 flex justify-between items-center capitalize text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Filter berdasarkan status kehadiran">
                  <SelectValue placeholder="Filter By" />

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
              <Select name="sorting_status" value={sort} onValueChange={listing.setSort}>
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer" aria-label="Urutkan RSVP">
                  <SelectValue placeholder="Sort By" />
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
          </div>
        </div>

        {/* Main Content Section */}
        <div aria-busy={listing.busy}>
          <RsvpTable
            rsvps={rsvps.data}
            actions={{ onOverride: handleOverrideRsvp }}
          />
        </div>

        <ManagementPagination
          meta={rsvps}
          unit="respons RSVP"
          label="Halaman RSVP"
          busy={listing.busy}
          onPage={listing.setPage}
        />
      </div>
    </>
  );
}
