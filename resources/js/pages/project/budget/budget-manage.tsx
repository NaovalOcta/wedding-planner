import { Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import BudgetForm from './budget-form';
import BudgetTable from '@/components/project/budget/table';
import { budgetDummy } from '@/dummy_data/budget';
import { BudgetItem } from '@/types/project/budget';
import { Progress } from 'radix-ui';

export default function ManageBudget() {
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  // Handle Create Form with Drawer
  const handleCreateWithDrawer = (): void => {
    open<BudgetItem>({
      title: "Create New Budget",
      description: "Silahkan lengkapi data dibawah untuk membuat budget baru",
      render: ({ close }) => (
        <BudgetForm
          close={close}
        />
      )
    })
  }

  return (
    <>
      <Head title="Manage Budget" />
      <div className="m-5 sm:m-10 space-y-5">
        {/* Header Section */}
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Budget Management</h1>
            <p className="text-muted-foreground">Kelola Budget pernikahan dibawah ini</p>
          </div>
        </div>
        {/* Dashboard Budget */}
        <div className="w-full p-5 rounded-xl border border-border shadow-sm bg-card flex flex-col gap-4 break-all sm:break-normal">
          {/* Dashboard Card */}
          <div className="gap-5 flex flex-wrap justify-between pb-4 border-b border-border">
            {/* Total Estimation */}
            <div className="flex flex-col">
              <span className="text-xs text-muted-foreground font-medium uppercase tracking-wider">Total Estimasi</span>
              <span className="text-2xl font-extrabold text-foreground">Rp 100.000.000</span>
            </div>
            {/* Detail Paid & Left */}
            <div className="flex items-center gap-6 sm:border-l sm:border-border sm:pl-6">
              <div className="flex flex-col">
                <span className="text-xs text-muted-foreground font-medium">Terbayar</span>
                <span className="text-base font-bold text-emerald-600">Rp 10.000.000</span>
              </div>
              <div className="h-8 w-px bg-border hidden sm:block" />
              <div className="flex flex-col">
                <span className="text-xs text-muted-foreground font-medium">Sisa Pembayaran</span>
                <span className="text-base font-bold text-rose-600">Rp 90.000.000</span>
              </div>
            </div>
          </div>
          {/* Progress Bar Section */}
          <div className="flex flex-col gap-2">
            {/* Progress Informations */}
            <div className="flex flex-col sm:flex-row items-center justify-between text-xs">
              <span className="text-muted-foreground font-medium">Progress Pembayaran</span>
              <span className="font-bold text-foreground">10%</span>
            </div>
            {/* Visual Progress Bar */}
            <div className="w-full h-2.5 bg-secondary rounded-full overflow-hidden">
              <div
                className="h-full bg-primary transition-all duration-500 ease-in-out rounded-full"
                style={{ width: '10%' }}
              />
            </div>
          </div>
        </div>
        {/* Add Budget */}
        <Button
          onClick={handleCreateWithDrawer}
          className="hover:text-white"
          asChild
        >
          <div className="flex flex-row items-center">
            <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
            <p>Tambah Budget</p>
          </div>
        </Button>
        {/** Filter Section */}
        <div className="w-full gap-5 flex flex-col lg:flex-row justify-between">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari Budget yang anda inginkan..."
          />
          <div className="w-auto gap-5 flex flex-col sm:flex-row items-start sm:items-center ">
            {/* Filter */}
            <div className="w-full min-w-0 sm:min-w-55 max-w-55 gap-2 flex items-start">
              <Select name="filter_status">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center ">
                    <SelectValue placeholder="Filter" />
                    <Filter className="size-5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  <SelectItem value="venue" className="cursor-pointer">Venue</SelectItem>
                  <SelectItem value="decoration" className="cursor-pointer">Decoration</SelectItem>
                  <SelectItem value="catering" className="cursor-pointer">Catering</SelectItem>
                  <SelectItem value="outfit" className="cursor-pointer">Outfit</SelectItem>
                  <SelectItem value="invitation" className="cursor-pointer">Invitation</SelectItem>
                  <SelectItem value="souvenir" className="cursor-pointer">Souvenir</SelectItem>
                  <SelectItem value="entertainment" className="cursor-pointer">Entertainment</SelectItem>
                  <SelectItem value="other" className="cursor-pointer">Other</SelectItem>
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 sm:min-w-65 max-w-65 gap-2 flex items-center ">
              <Select name="sorting_status">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="gap-5 flex justify-between items-center">
                    <SelectValue placeholder="Sort By" />
                    <ArrowUpDown className="size-5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all" className="cursor-pointer">Semua</SelectItem>
                  <SelectItem value="name_asc" className="cursor-pointer">Nama (A - Z)</SelectItem>
                  <SelectItem value="name_desc" className="cursor-pointer">Nama (Z - A)</SelectItem>
                  <SelectItem value="estimated_amount_asc" className="cursor-pointer">Jumlah Estimasi (Asc)</SelectItem>
                  <SelectItem value="estimated_amount_desc" className="cursor-pointer">Jumlah Estimasi (Desc)</SelectItem>
                  <SelectItem value="total_paid_asc" className="cursor-pointer">Total Terbayar (Asc)</SelectItem>
                  <SelectItem value="total_paid_desc" className="cursor-pointer">Total Terbayar (Desc)</SelectItem>
                  <SelectItem value="remaining_amount_asc" className="cursor-pointer">Sisa Pembayaran (Asc)</SelectItem>
                  <SelectItem value="remaining_amount_desc" className="cursor-pointer">Sisa Pembayaran (Desc)</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>
        {/* Main Content Section */}
        <BudgetTable
          budgets={budgetDummy}
        />
      </div>
    </>
  );
}

// ManageBudget.layout = {
//   breadcrumbs: [
//     {
//       title: 'Manage Invited Project',
//       href: member_invited_projects(),
//     },
//   ],
// };

