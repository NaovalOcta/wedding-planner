import { Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, CalendarClock, CalendarDays, CheckCircle2, ChevronLeft, ChevronRight, CircleX, Clock3, Filter, MapPin, Plus } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { eventDummy } from '@/dummy_data/event';
import { eventRundownDummy } from '@/dummy_data/event_rundown';
import { EventRundownItem } from '@/types/project/event_rundown';
import EventRundownForm from '@/components/project/event/rundown/rundown-form';
import EventRundownTable from '@/components/project/event/rundown/table';
import EventRundownTimeline from './component/timeline';

type manageRundownProps = {
  role: string;
  id: number;
  event_id: number;
}

export default function ManageRundown({ role, id, event_id }: manageRundownProps) {
  // Get current url
  // const { url } = usePage();
  // Identify role from URL
  // const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Event Rundown Dummy Database
  const dummyDatabase = eventRundownDummy;
  // Event Dummy Database
  const eventDatabase = eventDummy[event_id];

  // Handle Create Form with Drawer
  const handleCreateWithDrawer = (): void => {
    open<EventRundownItem>({
      title: "Create New Event Rundown",
      description: "Silahkan lengkapi data dibawah untuk membuat event rundown baru",
      render: ({ close }) => (
        <EventRundownForm
          close={close}
        />
      )
    })
  }

  // Used to color the tag
  const getStatusColor = (status: string) => {
    switch (status) {
      case 'pending':
        return 'bg-yellow-600';
      case 'planned':
        return 'bg-blue-500';
      case 'finished':
        return 'bg-emerald-600';
      case 'canceled':
      default:
        return 'bg-red-600';
    }
  };

  return (
    <>
      <Head title="Manage Event Rundown" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">{eventDatabase.title} Rundown</h1>
            <p className="text-muted-foreground">Kelola Event Rundown pernikahan dibawah ini</p>
          </div>
        </div>
        {/* Dashboard overview */}
        <section className="space-y-4">
          {/* Total events Rundown */}
          <div className="w-full rounded-xl border border-border bg-card p-5 text-center sm:text-start">
            <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
              <span className="text-sm text-muted-foreground">
                Total Event Rundown
              </span>
              <div className="rounded-lg bg-blue-100 p-2 text-blue-700">
                <CalendarDays className="size-5" />
              </div>
            </div>
            <p className="mt-4 text-3xl font-semibold">
              {dummyDatabase.length}
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
              Seluruh event Rundown tercatat
            </p>
          </div>
        </section>
        {/* <EventRundownTimeline
          items={dummyDatabase}
          eventStatus={eventDatabase.status}
        /> */}
        {/* Add Event Rundown */}
        <Button
          onClick={handleCreateWithDrawer}
          className="hover:text-white"
          asChild
        >
          <div className="flex flex-row items-center">
            <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
            <p>Tambah Event Rundown</p>
          </div>
        </Button>
        {/** Search Section */}
        <div className="w-full gap-5 flex flex-col lg:flex-row justify-between">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari Event Rundown yang anda inginkan..."
          />
          {/** Filter and Sort Section */}
          <div className="w-auto gap-5 flex flex-col md:flex-row items-end ">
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
                  <SelectItem value="title_asc" className="cursor-pointer">Title (A - Z)</SelectItem>
                  <SelectItem value="title_desc" className="cursor-pointer">Title (Z - A)</SelectItem>
                  <SelectItem value="date_newewst" className="cursor-pointer">Date (Newest)</SelectItem>
                  <SelectItem value="date_oldest" className="cursor-pointer">Date (Oldest)</SelectItem>
                  <SelectItem value="start_date_asc" className="cursor-pointer">Start Date (Asc)</SelectItem>
                  <SelectItem value="start_date_desc" className="cursor-pointer">Start Date (Desc)</SelectItem>
                  <SelectItem value="duration_asc" className="cursor-pointer">Duration (Asc)</SelectItem>
                  <SelectItem value="duration_desc" className="cursor-pointer">Duration (Desc)</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>

        {/* Main Content Section */}
        <EventRundownTable
          event={eventDummy[0]}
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

