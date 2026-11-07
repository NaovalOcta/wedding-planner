import React, { useState } from 'react';
import {
  Bell,
  CheckCheck,
  CalendarClock,
  UserCheck,
  Wallet,
  Sparkles,
  ArrowRight,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { notification as project_notification } from '@/routes/project';
import { Link, usePage } from '@inertiajs/react';
import { dummyNotifications } from '@/dummy_data/notification';
import { NotificationItem } from '@/types/project/notification';

export function NotificationDropdown() {
  /**
   * Get all notification
   * Sort by date and read_status  
   */
  const INITIAL_SORTED_NOTIFICATIONS = [...dummyNotifications].sort((a, b) => {
    return Number(a.read_status) - Number(b.read_status) || b.date.getTime() - a.date.getTime();
  });

  // State for Notification
  const [notifications, setNotifications] = useState<NotificationItem[]>(INITIAL_SORTED_NOTIFICATIONS);
  // Find and get user role from url 
  const { url } = usePage();
  const role = url.includes('/admin/') ? 'admin' : 'member';
  // Find and get project ID from URL
  const projectIdMatch = url.match(/\/project\/(\d+)/);
  const projectId = projectIdMatch ? projectIdMatch[1] : '1';

  // Unred Notification Count
  const unreadCount = notifications.filter((n) => !n.read_status).length;

  /**
   * Handler to mark all notification as read
   */
  const handleMarkAllAsRead = () => {
    setNotifications((prev) => prev.map((n) => ({ ...n, read: true })));
  };

  /**
   * Handler to mark specific notification as read   
   */
  const handleItemClick = (id: number) => {
    setNotifications((prev) =>
      prev.map((n) => (n.notification_id === id ? { ...n, read: true } : n))
    );
  };

  /**
   * Handler to get notification icon based on type
   */
  const getNotificationIcon = (type: NotificationItem['source_type']) => {
    switch (type) {
      case 'rsvp':
        return <UserCheck className="size-4 text-emerald-500" />;
      case 'task':
        return <CalendarClock className="size-4 text-amber-500" />;
      case 'budget':
        return <Wallet className="size-4 text-blue-500" />;
      case 'event':
      default:
        return <Sparkles className="size-4 text-rose-500" />;
    }
  };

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

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="ghost"
          size="icon"
          className="relative size-9 rounded-full text-muted-foreground hover:text-foreground cursor-pointer"
          title="Notifikasi"
        >
          <Bell className="size-4.5" />
          {unreadCount > 0 && (
            <>
              {/* Pulse Animation, IF unread notification exist */}
              <span className="absolute top-1.5 right-1.5 size-2 rounded-full bg-rose-500 animate-ping" />
              {/* Number Badge, IF unread notification exist */}
              <span className="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-xs font-bold text-white ring-2 ring-background">
                {unreadCount}
              </span>
            </>
          )}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="max-w-96 w-auto sm:w-96 rounded-xl p-0 shadow-lg">
        {/* Dropdown Header Section */}
        <DropdownMenuLabel className="p-4 flex items-center justify-between border-b">
          <div className="flex items-center gap-2">
            <span className="font-semibold text-sm">Notification</span>
            {unreadCount > 0 && (
              <span className="rounded-full bg-rose-500/10 px-2 py-0.5 text-xs font-semibold text-rose-600 dark:text-rose-400">
                {unreadCount} baru
              </span>
            )}
          </div>
          {unreadCount > 0 && (
            <Button
              variant="link"
              onClick={handleMarkAllAsRead}
              className="gap-1 flex items-center group transition-all duration-200  text-emerald-500 hover:text-emerald-600 cursor-pointer"
              asChild
            >
              <div className="space-x-1.5">
                <CheckCheck className="size-4" />
                <span className="max-w-0 group-hover:max-w-20 opacity-0 group-hover:opacity-100 whitespace-nowrap transition-all duration-200 ease-in-out text-xs">
                  Mark all as read
                </span>
              </div>
            </Button>
          )}
        </DropdownMenuLabel>

        {/* Notification List */}
        <div className="max-h-80 overflow-y-auto divide-y divide-border/60">
          {notifications.length === 0 ? (
            <div className="py-8 text-center text-xs text-muted-foreground">
              Tidak ada notifikasi saat ini
            </div>
          ) : (
            notifications.map((item) => (
              <DropdownMenuItem
                key={item.notification_id}
                onClick={() => handleItemClick(item.notification_id)}
                className={`p-3.5 flex items-start gap-3 cursor-pointer transition-colors focus:bg-muted/60 ${!item.read_status ? 'bg-primary/5 dark:bg-primary/10' : ''
                  }`}
              >
                <div className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-background border shadow-2xs">
                  {getNotificationIcon(item.source_type)}
                </div>

                <div className="flex-1 space-y-1">
                  <div className="flex items-center justify-between gap-2">
                    <p className={`text-xs ${!item.read_status ? 'font-semibold text-foreground' : 'font-medium text-foreground/80'}`}>
                      {item.title}
                    </p>
                    <span className="text-xs text-muted-foreground shrink-0">{getTimeDate(item.date)}</span>
                  </div>
                  <p className="text-xs text-muted-foreground line-clamp-2 leading-relaxed">
                    {item.message}
                  </p>
                </div>

                {!item.read_status && (
                  <span className="mt-1.5 size-1.5 rounded-full bg-rose-500 shrink-0" />
                )}
              </DropdownMenuItem>
            ))
          )}
        </div>

        <DropdownMenuSeparator className="m-0" />
        <div className="p-2 bg-muted/20">
          <Link
            title="Lihat Semua Notifikasi"
            href={project_notification({
              role: role,
              id: projectId,
            })}
            className="w-full flex items-center justify-center gap-1.5 py-2 px-3 text-xs font-semibold text-primary hover:bg-primary/10 rounded-lg transition-colors group cursor-pointer"
          >
            <span>See all Notification</span>
            <ArrowRight className="size-3.5 transition-transform group-hover:translate-x-0.5" />
          </Link>
        </div>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}