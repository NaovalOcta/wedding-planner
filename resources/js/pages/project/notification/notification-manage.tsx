import { useState, useMemo } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import {
  Bell,
  CheckCheck,
  CalendarClock,
  UserCheck,
  Wallet,
  Sparkles,
  Search,
  Trash2,
  Check,
  Inbox,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { dummyNotifications } from '@/dummy_data/notification';
import { NotificationItem, CategoryStatusEnum } from '@/types/project/notification';
import { notification as project_notification } from '@/routes/project';

export default function NotificationManage() {
  /**
   * Get all notification
   * Sort by date and read_status  
   */
  const INITIAL_SORTED_NOTIFICATIONS = [...dummyNotifications].sort((a, b) => {
    return Number(a.read_status) - Number(b.read_status) || b.date.getTime() - a.date.getTime();
  });

  // Find and get user role from url 
  const { url } = usePage();
  const role = url.includes('/admin/') ? 'admin' : 'member';
  // Find and get project ID from URL
  const projectIdMatch = url.match(/\/project\/(\d+)/);
  const projectId = projectIdMatch ? projectIdMatch[1] : '1';
  // Notification State
  const [notifications, setNotifications] = useState<NotificationItem[]>(INITIAL_SORTED_NOTIFICATIONS);
  // Selected Filter State
  const [selectedFilter, setSelectedFilter] = useState<'all' | 'unread' | CategoryStatusEnum>('all');
  // Search State
  const [searchQuery, setSearchQuery] = useState('');

  /**
   * Get notification icon based on notification type
   */
  const getNotificationIcon = (type: CategoryStatusEnum) => {
    const defaultStyle = "size-6"
    switch (type) {
      case 'rsvp':
        return <UserCheck className={`${defaultStyle} text-emerald-500`} />;
      case 'task':
        return <CalendarClock className={`${defaultStyle} text-amber-500`} />;
      case 'budget':
        return <Wallet className={`${defaultStyle} text-blue-500`} />;
      case 'event':
        return <Sparkles className={`${defaultStyle} text-purple-500`} />;
      default:
        return <Bell className={`${defaultStyle} text-primary`} />;
    }
  };

  /**
   * Get Badge style and label based on notification type 
   */
  const getTypeBadge = (type: CategoryStatusEnum) => {
    switch (type) {
      case 'rsvp':
        return <Badge variant="outline" className="bg-emerald-500/10 text-emerald-600 border-emerald-500/20 text-xs">RSVP</Badge>;
      case 'task':
        return <Badge variant="outline" className="bg-amber-500/10 text-amber-600 border-amber-500/20 text-xs">Tugas</Badge>;
      case 'budget':
        return <Badge variant="outline" className="bg-blue-500/10 text-blue-600 border-blue-500/20 text-xs">Budget</Badge>;
      case 'event':
        return <Badge variant="outline" className="bg-purple-500/10 text-purple-600 border-purple-500/20 xs">Acara</Badge>;
    }
  };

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
   * Handler for marking a singular notification as read
   */
  const handleMarkAsRead = (id: number) => {
    setNotifications((prev) =>
      prev.map((item) => (item.notification_id === id ? { ...item, read: true } : item))
    );
  };

  /**
   * Handler for marking all notification AS read
   */
  const handleMarkAllAsRead = () => {
    setNotifications((prev) => prev.map((item) => ({ ...item, read: true })));
  };

  /**
   * Delete singular notification
   */
  const handleDeleteNotification = (id: number) => {
    setNotifications((prev) => prev.filter((item) => item.notification_id !== id));
  };

  /**
   * Delete all notification
   */
  const handleClearAll = () => {
    setNotifications([]);
  };

  /**
   * Filter Notifcation based of selected filter and search query
   * NOTE: Updated from notifications | selectedFilter | searchQuery
   */
  const filteredNotifications = useMemo(() => {
    return notifications.filter((item) => {
      // Notification Category Filter
      const matchesFilter =
        selectedFilter === 'all'
          ? true
          : selectedFilter === 'unread'
            ? !item.read_status
            : item.source_type === selectedFilter;

      // Search filter
      const matchesSearch =
        item.title.toLowerCase().includes(searchQuery.toLowerCase()) ||
        item.message.toLowerCase().includes(searchQuery.toLowerCase());

      return matchesFilter && matchesSearch;
    });
  }, [notifications, selectedFilter, searchQuery]);

  // Count unread notification
  const unreadCount = notifications.filter((n) => !n.read_status).length;

  // Get the filtered notification count
  const notificationCategoryCount = (category: string) => {
    return notifications.filter((n) => n.source_type == category).length
  }

  /**
   * Get time from notification date
   */
  const getTimeDate = (date: Date) => {
    const now = new Date();
    const diff = now.getTime() - date.getTime();
    const minutes = Math.floor(diff / 60000);
    const hours = Math.floor(diff / 3600000);
    const days = Math.floor(diff / 86400000);

    if (minutes < 1) return 'Baru saja';
    if (minutes < 60) return `${minutes} menit yang lalu`;
    if (hours < 24) return `${hours} jam yang lalu`;
    if (days < 7) return `${days} hari yang lalu`;
    return date.toLocaleDateString('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    });
  }

  /**
   * Get notification url based on notification type
   */
  // const getNotificationUrl = (source_type: CategoryStatusEnum, action_url: string) => {
  //   switch (source_type) {
  //     case 'rsvp':
  //       return route(action_url, {
  //         role: role,
  //         id: projectId
  //       });
  //     case 'task':
  //       return route(action_url, {
  //         role: role,
  //         id: projectId
  //       });
  //     case 'budget':
  //       return route(action_url, {
  //         role: role,
  //         id: projectId
  //       });
  //     case 'event':
  //       return route(action_url, {
  //         role: role,
  //         id: projectId
  //       });
  //   }
  // };



  return (
    <>
      <Head title="Notifikasi" />
      <div className="w-full mx-auto p-10 space-y-6 break-all sm:break-normal">
        {/* Header Section */}
        <div className="gap-4 flex flex-wrap sm:items-center sm:justify-between">
          <div>
            <div className="gap-3 flex flex-wrap items-center">
              <h1 className="text-3xl font-bold tracking-tight text-foreground">Notification Center</h1>
              {unreadCount > 0 && (
                <span className="px-2.5 py-0.5 rounded-full border border-rose-300 bg-rose-500/10 text-xs font-semibold text-rose-600 dark:text-rose-400">
                  {unreadCount} belum dibaca
                </span>
              )}
            </div>
            <p className="mt-1 text-sm text-muted-foreground ">
              Pantau seluruh pembaruan aktivitas, RSVP, tenggat waktu, dan anggaran pernikahan Anda.
            </p>
          </div>
          {/* Action Header */}
          <div className="gap-2 flex flex-wrap items-center">
            {unreadCount > 0 && (
              <Button
                variant="outline"
                onClick={handleMarkAllAsRead}
                className="gap-1.5 flex items-center text-white hover:text-white bg-emerald-500 hover:bg-emerald-600/80 cursor-pointer"
                asChild
              >
                <div className="flex flex-wrap items-center">
                  <CheckCheck className="size-4" />
                  Mark all as Read
                </div>
              </Button>
            )}
            {notifications.length > 0 && (
              <Button
                onClick={handleClearAll}
                className="cursor-pointer text-white bg-red-500 hover:bg-red-600"
                asChild
              >
                <div className="flex flex-wrap items-center">
                  <Trash2 className="mr-1 size-4" />
                  Delete all Notification
                </div>
              </Button>
            )}
          </div>
        </div>
        {/* Search bar and filter section */}
        <div className="gap-5 flex flex-wrap items-start lg:items-center justify-between">
          {/* Search bar */}
          <div className="w-full max-w-md relative">
            <Search className="hidden sm:block absolute left-3 top-1/2 -translate-y-1/2 size-4 text-muted-foreground" />
            <Input
              placeholder="Cari notifikasi..."
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              className="pl-4 sm:pl-9 text-sm"
            />
          </div>
          {/* Filter */}
          <div className="gap-1.5 flex flex-wrap items-center">
            {[
              { id: 'all', label: 'All' },
              { id: 'unread', label: `Unread (${unreadCount})` },
              { id: 'rsvp', label: `RSVP (${notificationCategoryCount('rsvp')})` },
              { id: 'task', label: `Task (${notificationCategoryCount('task')}` },
              { id: 'budget', label: `Budget (${notificationCategoryCount('budget')})` },
              { id: 'event', label: `Event (${notificationCategoryCount('event')})` },
            ].map((tab) => (
              <Button
                key={tab.id}
                variant={selectedFilter === tab.id ? 'default' : 'outline'}
                onClick={() => setSelectedFilter(tab.id)}
                className="h-auto cursor-pointer"
              >
                {tab.label}
              </Button>
            ))}
          </div>
        </div>

        {/* Notification card list section */}
        <div className="space-y-3">
          {/* Empty notification state */}
          {filteredNotifications.length === 0 ? (
            <div className="py-16 flex flex-col items-center justify-center rounded-xl border border-dashed text-center">
              <div className="mb-3 flex size-14 items-center justify-center rounded-full bg-muted/60">
                <Inbox className="size-7 text-muted-foreground" />
              </div>
              <h3 className="text-base font-semibold text-foreground">Tidak Ada Notifikasi</h3>
              <p className="max-w-sm mt-1 text-xs text-muted-foreground">
                {searchQuery
                  ? `Tidak ditemukan notifikasi dengan kata kunci "${searchQuery}".`
                  : 'Belum ada notifikasi pada kategori yang Anda pilih.'}
              </p>
            </div>
          ) : (
            filteredNotifications.map((item) => (
              <div
                key={item.notification_id}
                className="p-4 gap-4 flex flex-col sm:flex-row items-start sm:items-center justify-between rounded-xl border transition-all duration-2 bg-card border-border hover:border-border/80"
              >
                {/* Left Side: Notification card */}
                <div className="gap-4 flex flex-col sm:flex-row items-center ">
                  {/* Notification Icon */}
                  <div className="mt-1 flex size-12 shrink-0 items-center justify-center rounded-xl bg-background border shadow-xs">
                    {getNotificationIcon(item.source_type)}
                  </div>
                  {/* Notification Content */}
                  <div className="space-y-1.5">
                    <div className="gap-2 flex flex-col sm:flex-row items-center">
                      <h3 className={`text-sm ${!item.read_status ? 'font-bold text-foreground' : 'font-medium text-foreground/80'} hover:text-accent`}>
                        {/* Action button to navigate the related page */}
                        <Link
                          href={project_notification({
                            role: role,
                            id: projectId
                          })}
                          title="Buka halaman terkait"
                        >
                          {item.title}
                        </Link>
                      </h3>
                      <div className="gap-1 flex flex-wrap items-center">
                        {getTypeBadge(item.source_type)}
                        {!item.read_status && (
                          <span className="inline-flex size-2 rounded-full bg-rose-500" />
                        )}
                      </div>
                    </div>
                    <p className="text-xs text-muted-foreground leading-relaxed text-center sm:text-start">
                      {item.message}
                    </p>
                    <div className="w-full pt-1 gap-2 flex flex-wrap justify-center sm:justify-start items-center text-center text-xs text-muted-foreground">
                      {item.date && (
                        <>
                          <span>
                            {item.date
                              ? handleDateFormat(item.date)
                              : handleDateFormat(new Date())
                            }
                          </span>
                          <span className="">•</span>
                        </>
                      )}
                      <span>{getTimeDate(item.date)}</span>
                    </div>
                  </div>
                </div>
                {/* Right Side: Action Buttons */}
                <div className="w-full sm:w-auto gap-1 flex flex-wrap justify-center sm:justify-start items-center sm:items-start">
                  {/* Mark read button */}
                  {!item.read_status && (
                    <Button
                      variant="ghost"
                      onClick={() => handleMarkAsRead(item.notification_id)}
                      className="text-emerald-600 hover:text-emerald-600 hover:bg-emerald-100 cursor-pointer"
                      title="Tandai sudah dibaca"
                    >
                      <Check className="size-4.5" />
                    </Button>
                  )}
                  {/* Delete notification button */}
                  <Button
                    variant="ghost"
                    onClick={() => handleDeleteNotification(item.notification_id)}
                    className="transition-all duration-200 text-rose-500 hover:text-rose-500 hover:bg-rose-500/10 cursor-pointer"
                    title="Hapus notifikasi"
                  >
                    <Trash2 className="size-4.5" />
                  </Button>
                </div>
              </div>
            ))
          )}
        </div>
      </div>
    </>
  );
}