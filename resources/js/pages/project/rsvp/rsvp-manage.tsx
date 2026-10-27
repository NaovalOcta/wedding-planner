import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { rsvpDummy } from '@/dummy_data/rsvp';
import RsvpTable from '@/components/project/rsvp/table';
import { rsvpAttendanceStatus } from '@/types/project/rsvp';
import { self_registration } from "@/routes/form";

export default function ManageRSVP() {
  // Get current url
  const { url } = usePage();
  // Identify role from URL
  const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  // /**
  //  * Handle share link
  //  */
  // const handleSharelink = (): void => {
  //   if (window.confirm(`Anda berhasil membagikan link!`)) {
  //     // TODO: Panggil fungsi sharelink
  //   }
  // }

  /**
   * Handle regenerate link
   */
  const handleRegenerateLink = (): void => {
    if (window.confirm(`Anda berhasil meregenerasi link!`)) {
      // TODO: Panggil fungsi regenerateLink
    }
  }

  /**
   * Handle view expired link
   */
  const handleViewExpiredLink = (): void => {
    if (window.confirm(`Anda berhasil melihat link yang expired!`)) {
      // TODO: Panggil fungsi View expiredLink
    }
  }

  return (
    <>
      <Head title="Manage RSVP" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">RSVP Management</h1>
            <p className="text-muted-foreground">Kelola RSVP pernikahan dibawah ini</p>
          </div>
          <div className="gap-2 flex flex-wrap items-center justify-center">
            {/* Share Link */}
            <Button
              asChild
            >
              <Link title="Lihat Self Registration Form" href={self_registration()}>
                <div className="flex flex-col sm:flex-row items-center">
                  <i className="fa-solid fa-share mr-2"></i>
                  <p>Sharelink</p>
                </div>
              </Link>
            </Button>
            {/* Regenerate Link */}
            <Button
              variant="outline"
              onClick={() => handleRegenerateLink()}
              asChild
            >
              <div className="flex flex-col sm:flex-row items-center">
                <i className="fa-solid fa-refresh mr-2"></i>
                <p>Regenerate Link</p>
              </div>
            </Button>
          </div>
        </div>
        {/** Search Section */}
        <div className="w-full gap-5 flex flex-col 2xl:flex-row justify-between">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari RSVP yang anda inginkan..."
          />
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
            {/* RSVP Filter */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-start">
              <Select name="filter">
                <SelectTrigger className="w-full px-4 py-2 gap-5 flex justify-between items-center capitalize text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <SelectValue placeholder="Filter By" />
                  <Filter className="size-4.5" />
                </SelectTrigger>
                <SelectContent className="capitalize">
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  {rsvpAttendanceStatus
                    .map((status) => (
                      <SelectItem key={status} value={status} className="cursor-pointer">
                        {status}
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-center ">
              <Select name="sorting_status">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="gap-5 flex justify-between items-center">
                    <SelectValue placeholder="Sort By" />
                    <ArrowUpDown className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  <SelectItem value="name_asc" className="cursor-pointer">Name (A - Z)</SelectItem>
                  <SelectItem value="name_desc" className="cursor-pointer">Name (Z - A)</SelectItem>
                  <SelectItem value="newest" className="cursor-pointer">Date (Newest)</SelectItem>
                  <SelectItem value="oldest" className="cursor-pointer">Date (Oldest)</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>

        {/* Main Content Section */}
        <RsvpTable
          rsvps={rsvpDummy}
        />
      </div>
    </>
  );
}

// ManageChecklist.layout = {
//   breadcrumbs: [
//     {
//       title: 'Manage Invited Project',
//       href: member_invited_projects(),
//     },
//   ],
// };

