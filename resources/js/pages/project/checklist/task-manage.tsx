import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { checklistDummy } from '@/dummy_data/checklist';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowLeft, ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { TaskItem } from '@/types/project/checklist-task';
import TaskForm from '../../../components/project/checklist/task/task-form';
import TaskTable from '@/components/project/checklist/task/table';
import { checklist as project_checklist } from '@/routes/project';

export default function ManageTask() {
  // Get current url
  const { url } = usePage();
  // Identify role from URL
  const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  // Handle Create Form with Drawer
  const handleCreateWithDrawer = (): void => {
    open<TaskItem>({
      title: "Create New Task",
      description: "Silahkan lengkapi data dibawah untuk membuat checklist baru",
      render: ({ close }) => (
        <TaskForm
          close={close}
        />
      )
    })
  }

  return (
    <>
      <Head title="Manage Task" />
      <div className="m-5 sm:m-10 space-y-5">
        <div>
          <Link
            href={project_checklist({
              role: role,
              id: 1
            })}
            className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
          >
            <i className="fa-solid fa-arrow-left" />
            <span>
              Checklist Management
            </span>
          </Link>
        </div>
        {/* Header Section */}
        <Button
          variant="action"
          size="noinset"
          className="text-muted-foreground"
          asChild
        >
          <Link href={project_checklist({
            role: 'admin',
            id: '1'
          })}>
            <ArrowLeft className="size-5 mr-2" />
            Back to Checklist Management
          </Link>
        </Button>
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Task Management</h1>
            <p className="text-muted-foreground">Kelola Task pernikahan dibawah ini</p>
          </div>
          {/* Add Task */}
          <Button
            onClick={handleCreateWithDrawer}
            className="hover:text-white"
            asChild
          >
            <div className="flex flex-row items-center">
              <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
              <p>Tambah Task</p>
            </div>
          </Button>
        </div>
        {/** Filter Section */}
        <div className="w-full gap-5 flex flex-col lg:flex-row justify-between">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari Task yang anda inginkan..."
          />
          <div className="w-auto gap-5 flex flex-col sm:flex-row items-start sm:items-center ">
            {/* Filter */}
            <div className="w-full min-w-0 sm:min-w-55 max-w-55 gap-2 flex items-start">
              <Select name="filter_status">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center">
                    <SelectValue placeholder="Filter" />
                    <Filter className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  <SelectItem value="todo" className="cursor-pointer">To Do</SelectItem>
                  <SelectItem value="in progress" className="cursor-pointer">In Progress</SelectItem>
                  <SelectItem value="completed" className="cursor-pointer">Completed</SelectItem>
                  <SelectItem value="canceled" className="cursor-pointer">Canceled</SelectItem>
                  <SelectItem value="overdue" className="cursor-pointer">Overdue</SelectItem>
                  <SelectItem value="high" className="cursor-pointer">High Priority</SelectItem>
                  <SelectItem value="medium" className="cursor-pointer">Medium Priority</SelectItem>
                  <SelectItem value="low" className="cursor-pointer">Low Priority</SelectItem>
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 sm:min-w-50  max-w-50 gap-2 flex items-center ">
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
        <TaskTable
          checklist={checklistDummy[0]}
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

