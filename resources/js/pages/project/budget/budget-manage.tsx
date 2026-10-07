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
        </div>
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
            <div className="w-full min-w-0 sm:min-w-50 max-w-50 gap-2 flex items-start">
              <Select name="filter_status">
                <SelectTrigger className="w-full px-4 py-2 outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center">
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
            <div className="w-full min-w-0 sm:min-w-50  max-w-50 gap-2 flex items-center ">
              <Select name="sorting_status">
                <SelectTrigger className="w-full px-4 py-2 outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="gap-5 flex justify-between items-center">
                    <SelectValue placeholder="Sort By" />
                    <ArrowUpDown className="size-5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  <SelectItem value="name_asc" className="cursor-pointer">Name (A - Z)</SelectItem>
                  <SelectItem value="name_desc" className="cursor-pointer">Name (Z - A)</SelectItem>
                  <SelectItem value="estimated_amount_asc" className="cursor-pointer">Estimated Amount (Asc)</SelectItem>
                  <SelectItem value="estimated_amount_desc" className="cursor-pointer">Estimated Amount (Desc)</SelectItem>
                  <SelectItem value="total_paid_asc" className="cursor-pointer">Total Paid (Asc)</SelectItem>
                  <SelectItem value="total_paid_desc" className="cursor-pointer">Total Paid (Desc)</SelectItem>
                  <SelectItem value="remaining_amount_asc" className="cursor-pointer">Remaining Amount (Asc)</SelectItem>
                  <SelectItem value="remaining_amount_desc" className="cursor-pointer">Remaining Amount (Desc)</SelectItem>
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

