import { Head, Link, usePage } from '@inertiajs/react';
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
import { event as project_event } from '@/routes/project';
import { Badge } from '@/components/ui/badge';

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
  const eventDatabase = eventDummy.filter((event) => Number(event.event_id) === Number(event_id))[0];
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

  /**
   * Get Status Badge
   */
  const getStatusBadge = (status: string) => {
    const baseBadgeStyle = "w-auto px-5 text-white text-xs";

    switch (status) {
      case 'pending':
        return <Badge className={`${baseBadgeStyle} bg-orange-500 capitalize`}>{status}</Badge>;
      case 'finished':
        return <Badge className={`${baseBadgeStyle} bg-emerald-500 capitalize`}>{status}</Badge>;
      case 'canceled':
        return <Badge className={`${baseBadgeStyle} bg-red-500 capitalize`}>{status}</Badge>;
      default:
        return <Badge className={`${baseBadgeStyle} bg-blue-500 capitalize`}>{status}</Badge>;
    }
  };

  /**
   * Upcoming events
   * - Only event that will be held in the future (not yet completed or canceled)
   */
  const upcomingEvents = dummyDatabase
    .filter((eventRundonw) => {
      const startAt = new Date(eventRundonw.start_at);

      return (
        !Number.isNaN(startAt.getTime())
      );
    })
    .sort(
      (a, b) =>
        new Date(a.start_at).getTime()
        -
        new Date(b.start_at).getTime()
    );

  /**
   * Format Date to Indonesia Date format
   * Example: 09 Jan 2026
   */
  const handleDateFormat = (date: Date) => {
    return date.toLocaleDateString("id-ID", {
      year: "numeric",
      month: "short",
      day: "numeric",
    })
  }

  /**
   * Format DateTimeLocal to Time format
   * Example: 10:00
   */
  const handleTimeFormat = (date: Date): string => {
    const pad = (num: number) => String(num).padStart(2, '0');
    const hours = pad(date.getHours());
    const minutes = pad(date.getMinutes());

    return `${hours}:${minutes}`;
  };

  return (
    <>
      <Head title="Manage Event Rundown" />
      <div className="m-5 sm:m-10 space-y-5">
        <div>
          <Link
            href={project_event({
              role: role,
              id: id
            })}
            className="w-fit gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
          >
            <i className="fa-solid fa-arrow-left" />
            <span>
              Event Management
            </span>
          </Link>
        </div>
        <div className="gap-5 flex flex-col lg:flex-row justify-between items-center text-center lg:text-start break-all sm:break-normal">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">{eventDatabase.title} Rundown</h1>
            <p className="text-muted-foreground">Kelola Event Rundown pernikahan dibawah ini</p>
          </div>
          {getStatusBadge(eventDatabase.status || "planned")}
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
        {/* Nearest upcoming Events */}
        <section className="rounded-xl border border-border bg-card text-center sm:text-start">
          {/* Heading */}
          <div className="p-5 gap-3 flex flex-col sm:flex-row items-center justify-between border-b border-border">
            <div>
              <h2 className="text-lg font-semibold">
                Event Terdekat
              </h2>
              <p className="mt-1 text-sm text-muted-foreground">
                Jadwal berikutnya yang perlu Anda persiapkan.
              </p>
            </div>
            <div className="flex items-center justify-center gap-2 text-sm text-muted-foreground">
              <Clock3 className="size-4" />
              Diurutkan berdasarkan waktu terdekat
            </div>
          </div>
          {/* Appointment List */}
          <div className="divide-y divide-border">
            {upcomingEvents.length > 0 ? (
              upcomingEvents.map((eventRundonw) => (
                <div
                  key={eventRundonw.id}
                  className="flex flex-col gap-4 p-5 transition-colors hover:bg-muted/30 sm:flex-row sm:items-center"
                >
                  {/* Date block */}
                  <div className="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <span className="text-xl font-bold leading-none">
                      {new Date(eventRundonw.start_at).getDate()}
                    </span>
                    <span className="mt-1 text-xs uppercase">
                      {new Date(eventRundonw.start_at).toLocaleDateString(
                        'id-ID',
                        { month: 'short' }
                      )}
                    </span>
                  </div>
                  {/* Event Rundown information */}
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-col items-center gap-2 sm:flex-row">
                      <h3 className="font-semibold wrap-break-word">
                        {eventRundonw.activity_name}
                      </h3>
                    </div>
                    <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                      {eventRundonw.description || 'Tidak ada deskripsi.'}
                    </p>
                    <div className="mt-3 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 text-xs text-muted-foreground sm:justify-start">
                      <span className="flex items-center gap-1.5">
                        <CalendarDays className="size-3.5" />
                        {handleDateFormat(new Date(eventRundonw.start_at))} - {handleDateFormat(new Date(eventRundonw.start_at))}
                      </span>
                      <span className="flex items-center gap-1.5">
                        <Clock3 className="size-3.5" />
                        {handleTimeFormat(new Date(eventRundonw.start_at))} - {handleTimeFormat(new Date(eventRundonw.start_at))}
                      </span>
                    </div>
                  </div>
                </div>
              ))
            ) : (
              <div className="flex flex-col items-center justify-center px-5 py-12 text-center">
                <CalendarDays className="size-8 text-muted-foreground" />
                <h3 className="mt-4 font-semibold">
                  Tidak ada event terdekat
                </h3>
                <p className="mt-1 text-sm text-muted-foreground">
                  Belum ada jadwal mendatang yang perlu ditampilkan.
                </p>
              </div>
            )}
          </div>
        </section>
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
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>

        {/* Main Content Section */}
        <EventRundownTable
          event={eventDatabase}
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

