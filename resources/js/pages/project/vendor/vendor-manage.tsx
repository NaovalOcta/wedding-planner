import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { bookingStatus, paymentStatus, vendorCategory, VendorItem } from '@/types/project/vendor';
import VendorForm from '@/components/project/vendor/vendor-form';
import { vendorDummy } from '@/dummy_data/vendor';
import VendorTable from '@/components/project/vendor/table';

export default function ManageVendor() {
  // Get current url
  const { url } = usePage();
  // Identify role from URL
  const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  // Handle Create Form with Drawer
  const handleCreateWithDrawer = (): void => {
    open<VendorItem>({
      title: "Create New Vendor",
      description: "Silahkan lengkapi data dibawah untuk membuat vendor baru",
      render: ({ close }) => (
        <VendorForm
          close={close}
        />
      )
    })
  }

  return (
    <>
      <Head title="Manage Vendor" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-start text-start lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Vendor Management</h1>
            <p className="text-muted-foreground">Kelola Vendor pernikahan dibawah ini</p>
          </div>
          {/* Add Vendor */}
          <Button
            onClick={handleCreateWithDrawer}
            className="hover:text-white"
            asChild
          >
            <div className="flex flex-wrap text-center items-center">
              <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
              <p>Tambah Vendor</p>
            </div>
          </Button>
        </div>
        {/** Search Section */}
        <div className="w-full gap-5 flex flex-col xl:flex-row justify-between items-start xl:items-center">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari Vendor yang anda inginkan..."
          />
          {/** Filter and Sort Section */}
          <div className="w-full lg:w-auto gap-5 flex flex-col lg:flex-row items-start">
            {/* Vendor Category Filter */}
            <div className="w-full min-w-0 md:min-w-45 md:max-w-45 gap-2 flex items-start">
              <Select name="category_filter">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center capitalize">
                    <SelectValue placeholder="Category Filter" />
                    <Filter className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent className="capitalize">
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  {vendorCategory
                    .map((category) => (
                      <SelectItem key={category} value={category} className="cursor-pointer">
                        {category}
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
            </div>
            {/* Vendor Status Filter */}
            <div className="w-full min-w-0 md:min-w-45 md:max-w-45 gap-2 flex items-start">
              <Select name="status_filter">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center capitalize">
                    <SelectValue placeholder="Status Filter" />
                    <Filter className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent className="capitalize">
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  {bookingStatus
                    .map((status) => (
                      <SelectItem key={status} value={status} className="cursor-pointer">
                        {status}
                      </SelectItem>
                    ))}
                  {paymentStatus
                    .map((status) => (
                      <SelectItem key={status} value={status} className="cursor-pointer">
                        {status}
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 md:min-w-45 md:max-w-45 gap-2 flex items-center ">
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
                  <SelectItem value="due_date_asc" className="cursor-pointer">Due Date (Asc)</SelectItem>
                  <SelectItem value="due_date_desc" className="cursor-pointer">Due Date (Desc)</SelectItem>
                  <SelectItem value="priority_asc" className="cursor-pointer">Priority (Asc)</SelectItem>
                  <SelectItem value="priority_desc" className="cursor-pointer">Priority (Desc)</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>

        {/* Main Content Section */}
        <VendorTable
          vendors={vendorDummy}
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

