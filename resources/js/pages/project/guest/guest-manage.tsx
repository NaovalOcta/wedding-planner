import { Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { guestRelationship } from '@/types/project/guest';
import { guestDummy } from '@/dummy_data/guest';
import GuestTable from '@/components/project/guest/table';
import GuestAnalytics from './component/guest-analytic';
import { useDrawerForm } from '@/hooks/use-drawer-form';

export default function ManageGuest() {
  // // Get current url
  // const { url } = usePage();
  // // Identify role from URL
  // const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Database
  const dummyDatabase = guestDummy;

  /**
   * Function to handle import CSV or PDF
   */
  const handleImport = (type: "csv" | "pdf"): void => {
    if (window.confirm(`Anda berhasil mengimpor ${type} data!`)) {
    }
    // TODO: Call Import Function
  }

  /**
   * Function to handle export CSV or PDF
   */
  const handleExport = (type: "csv" | "pdf"): void => {
    if (window.confirm(`Anda berhasil mengeksport ${type} data!`)) {
    }
    // TODO: Call Export Function
  }

  return (
    <>
      <Head title="Manage Guest" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Guest Management</h1>
            <p className="text-muted-foreground">Kelola Guest pernikahan dibawah ini</p>
          </div>
        </div>
        {/* Guest Analytics Section */}
        <GuestAnalytics guests={dummyDatabase} />
        {/* Import, Export, and Print Section */}
        <div className="gap-5 flex flex-wrap items-center justify-between text-center sm:text-start">
          <div className="gap-2 flex flex-wrap items-center justify-center">
            {/* Import CSV */}
            <Button
              variant="outline"
              onClick={() => handleImport("csv")}
              asChild
            >
              <div className="flex flex-col sm:flex-row items-center">
                <i className="fa-solid fa-file-arrow-up mr-2"></i>
                <p>Import CSV</p>
              </div>
            </Button>
            {/* Export CSV */}
            <Button
              variant="outline"
              onClick={() => handleExport("csv")}
              asChild
            >
              <div className="flex flex-col sm:flex-row items-center">
                <i className="fa-solid fa-file-csv mr-2"></i>
                <p>Export CSV</p>
              </div>
            </Button>
            {/* Export PDF */}
            <Button
              variant="outline"
              onClick={() => handleExport("pdf")}
              asChild
            >
              <div className="flex flex-col sm:flex-row items-center">
                <i className="fa-solid fa-file-pdf mr-2"></i>
                <p>Export PDF</p>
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
            placeholder="Cari Guest yang anda inginkan..."
          />
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
            {/* Guest Filter */}
            <div className="w-full min-w-0 md:min-w-50 md:max-w-50 gap-2 flex items-start">
              <Select name="filter">
                <SelectTrigger className="w-full px-4 py-2 gap-5 flex justify-between items-center capitalize text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <SelectValue placeholder="Filter By" />
                  <Filter className="size-4.5" />
                </SelectTrigger>
                <SelectContent className="capitalize">
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  {guestRelationship
                    .map((category) => (
                      <SelectItem key={category} value={category} className="cursor-pointer">
                        {category}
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
        <GuestTable
          guests={dummyDatabase}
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

