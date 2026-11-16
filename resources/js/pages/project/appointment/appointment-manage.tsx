import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, CalendarClock, CalendarDays, CheckCircle2, CircleX, Clock3, Filter, MapPin, Plus } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { AppointmentItem, appointmentStatus } from '@/types/project/appointment';
import AppointmentTable from '@/components/project/appointment/table';
import { appointmentDummy } from '@/dummy_data/appointment';
import AppointmentForm from '@/components/project/appointment/appointment-form';

export default function ManageAppointment() {
  // Get current url
  const { url } = usePage();
  // Identify role from URL
  const role = url.includes('member') ? 'member' : 'admin';
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();
  // Dummy Database
  const dummyDatabase = appointmentDummy;

  // Handle Create Form with Drawer
  const handleCreateWithDrawer = (): void => {
    open<AppointmentItem>({
      title: "Create New Appointment",
      description: "Silahkan lengkapi data dibawah untuk membuat appointment baru",
      render: ({ close }) => (
        <AppointmentForm
          close={close}
        />
      )
    })
  }

  /**
   * Get count of appointment by status
   */
  const getAppointmentStatusCount = (status: string): number => {
    return dummyDatabase.filter((a) => a.status === status).length
  }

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

  /**
   * Upcoming events
   * - Only event that will be held in the future (not yet completed or canceled)
   */
  const upcomingAppointment = dummyDatabase
    .filter((appointment) => {
      const startAt = new Date(appointment.start_at);
      const status = String(appointment.status).toLowerCase();

      return (
        !Number.isNaN(startAt.getTime()) &&
        // startAt >= new Date() &&
        status === 'planned'
      );
    })
    .sort(
      (a, b) =>
        new Date(a.start_at).getTime()
        -
        new Date(b.start_at).getTime()
    );

  return (
    <>
      <Head title="Manage Appointment" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col lg:flex-row justify-between items-start text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Appointment Management</h1>
            <p className="text-muted-foreground">Kelola Appointment pernikahan dibawah ini</p>
          </div>
        </div>
        {/* Dashboard overview */}
        <section className="space-y-4 break-all sm:break-normal">
          {/* Total appointments */}
          <div className="w-full rounded-xl border border-border bg-card p-5 text-center sm:text-start">
            <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
              <span className="text-sm text-muted-foreground">
                Total Appointment
              </span>
              <div className="rounded-lg bg-blue-100 p-2 text-blue-700">
                <CalendarDays className="size-5" />
              </div>
            </div>
            <p className="mt-4 text-3xl font-semibold">
              {appointmentDummy.length}
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
              Seluruh appointment tercatat
            </p>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            {/* Upcoming appointments */}
            <div className="rounded-xl border border-border bg-card p-5 text-center sm:text-start">
              <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
                <span className="text-sm text-muted-foreground">
                  Planned
                </span>
                <div className="rounded-lg bg-purple-100 p-2 text-purple-700">
                  <CalendarClock className="size-5" />
                </div>
              </div>
              <p className="mt-4 text-3xl font-semibold">
                {getAppointmentStatusCount("planned")}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Belum selesai dan waktunya belum lewat
              </p>
            </div>
            {/* Completed */}
            <div className="rounded-xl border border-border bg-card p-5 text-center sm:text-start">
              <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
                <span className="text-sm text-muted-foreground">
                  Finished
                </span>
                <div className="rounded-lg bg-green-100 p-2 text-green-700">
                  <CheckCircle2 className="size-5" />
                </div>
              </div>
              <p className="mt-4 text-3xl font-semibold">
                {getAppointmentStatusCount("finished")}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Appointment yang telah selesai
              </p>
            </div>
            {/* Pending */}
            <div className="rounded-xl border border-border bg-card p-5 text-center sm:text-start">
              <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
                <span className="text-sm text-muted-foreground">
                  Pending
                </span>
                <div className="rounded-lg bg-amber-100 p-2 text-amber-700">
                  <Clock3 className="size-5" />
                </div>
              </div>

              <p className="mt-4 text-3xl font-semibold">
                {getAppointmentStatusCount("pending")}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Menunggu tindak lanjut
              </p>
            </div>
            {/* Canceled */}
            <div className="rounded-xl border border-border bg-card p-5 text-center sm:text-start">
              <div className="gap-2 flex flex-col sm:flex-row items-center justify-between">
                <span className="text-sm text-muted-foreground">
                  Canceled
                </span>
                <div className="rounded-lg bg-red-100 p-2 text-red-600">
                  <CircleX className="size-5" />
                </div>
              </div>

              <p className="mt-4 text-3xl font-semibold">
                {getAppointmentStatusCount("canceled")}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Appointment yang dibatalkan
              </p>
            </div>
          </div>
        </section>
        {/* Nearest upcoming appointments */}
        <section className="rounded-xl border border-border bg-card text-center sm:text-start break-all sm:break-normal">
          {/* Heading */}
          <div className="p-5 gap-3 flex flex-col sm:flex-row items-center justify-between border-b border-border">
            <div>
              <h2 className="text-lg font-semibold">
                Appointment Terdekat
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
            {upcomingAppointment.length > 0 ? (
              upcomingAppointment.slice(0, 5).map((appointment) => {
                return (
                  <div
                    key={appointment.appointment_id}
                    className="flex flex-col gap-4 p-5 transition-colors hover:bg-muted/30 sm:flex-row items-center"
                  >
                    {/* Date block */}
                    <div className="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl bg-primary/10 text-primary">
                      <span className="text-xl font-bold leading-none">
                        {appointment.start_at?.getDate()}
                      </span>
                      <span className="mt-1 text-xs uppercase">
                        {appointment.start_at?.toLocaleDateString(
                          'id-ID',
                          { month: 'short' }
                        )}
                      </span>
                    </div>
                    {/* Appointment information */}
                    <div className="min-w-0 flex-1">
                      {/* Title and Status */}
                      <div className="gap-2 flex flex-col sm:flex-row items-center">
                        <h3 className="font-semibold wrap-break-word">
                          {appointment.title}
                        </h3>
                        <span
                          className={`px-3 rounded-full  text-xs font-medium capitalize text-white ${getStatusColor(appointment.status)}`}
                        >
                          {appointment.status}
                        </span>
                      </div>
                      <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                        {appointment.description || 'Tidak ada deskripsi.'}
                      </p>
                      {/* Appointment Metadata (Start Date, Duration, and Location) */}
                      <div className="mt-3 gap-x-4 gap-y-2 flex flex-wrap items-center justify-center sm:justify-start text-xs text-muted-foreground">
                        {/* Start Date */}
                        <span className="flex flex-col sm:flex-row justify-center items-center gap-1.5">
                          <CalendarDays className="size-3.5" />
                          {appointment.start_at
                            ? handleDateFormat(appointment.start_at)
                            : handleDateFormat(new Date())}
                        </span>
                        {appointment.duration !== 0 &&
                          <span className="flex flex-col sm:flex-row justify-center items-center gap-1.5">
                            <Clock3 className="size-3.5" />
                            {new Date(appointment.start_at).toLocaleTimeString(
                              'id-ID',
                              {
                                hour: '2-digit',
                                minute: '2-digit',
                                hour12: false,
                              }
                            )}
                          </span>
                        }
                        {/* Location */}
                        {appointment.location && (
                          <span className="flex flex-col sm:flex-row justify-center items-center gap-1.5">
                            <MapPin className="size-3.5" />
                            {appointment.location}
                          </span>
                        )}
                      </div>
                    </div>
                    {/* Duration */}
                    <div className="shrink-0 sm:text-right">
                      <p className="text-xs text-muted-foreground">
                        Durasi
                      </p>
                      <p className="text-sm font-medium">
                        {appointment.duration === 0 ? "Tidak ditentukan" : appointment.duration + " menit"}
                      </p>
                    </div>
                  </div>
                );
              })
            ) : (
              <div className="flex flex-col items-center justify-center px-5 py-12 text-center">
                <div className="rounded-full bg-muted p-4">
                  <CalendarDays className="size-7 text-muted-foreground" />
                </div>
                <h3 className="mt-4 font-semibold">
                  Tidak ada appointment terdekat
                </h3>
                <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                  Belum ada jadwal mendatang. Buat appointment baru untuk
                  menambahkan jadwal Anda.
                </p>
                <Button
                  onClick={handleCreateWithDrawer}
                  variant="outline"
                  className="mt-4 gap-2"
                >
                  <Plus className="size-4" />
                  Buat Appointment
                </Button>
              </div>
            )}
          </div>
        </section>
        {/* Add Appointment */}
        <Button
          onClick={handleCreateWithDrawer}
          className="hover:text-white"
          asChild
        >
          <div className="flex flex-wrap text-center items-center">
            <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
            <p>Tambah Appointment</p>
          </div>
        </Button>
        {/** Search Section */}
        <div className="w-full gap-5 flex flex-col lg:flex-row justify-between items-start lg:items-center">
          {/* Search Bar */}
          <SearchBar
            id="search_bar"
            name="search_bar"
            placeholder="Cari Appointment yang anda inginkan..."
          />
          {/** Filter and Sort Section */}
          <div className="w-full md:w-auto gap-5 flex flex-col md:flex-row items-start">
            {/* Appointment Status Filter */}
            <div className="w-full min-w-0 md:min-w-45 max-w-45 gap-2 flex items-start">
              <Select name="status_filter">
                <SelectTrigger className="w-full px-4 py-2 text-sm outline-0 border border-border rounded-lg bg-card text-muted-foreground hover:text-accent hover:border-accent cursor-pointer">
                  <div className="w-full gap-5 flex justify-between items-center capitalize">
                    <SelectValue placeholder="Status Filter" />
                    <Filter className="size-4.5" />
                  </div>
                </SelectTrigger>
                <SelectContent className="capitalize">
                  <SelectItem value="all" className="cursor-pointer">All</SelectItem>
                  {appointmentStatus
                    .map((category) => (
                      <SelectItem key={category} value={category} className="cursor-pointer">
                        {category}
                      </SelectItem>
                    ))}
                </SelectContent>
              </Select>
            </div>
            {/* Sorting */}
            <div className="w-full min-w-0 md:min-w-45 max-w-45 gap-2 flex items-center ">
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
        <AppointmentTable
          appointments={appointmentDummy}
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

