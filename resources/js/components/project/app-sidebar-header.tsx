import { usePage } from '@inertiajs/react';
import { Heart } from 'lucide-react';
import { Separator } from '@/components/ui/separator';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { NotificationDropdown } from './notification-dropdown';
import { ThemeToggle } from './theme-toggle';
import { useInitials } from '@/hooks/use-initials';
import { dummyUser } from '@/dummy_data/user';
import { projectDummyData } from '@/dummy_data/wedding_project';
import type { Auth, BreadcrumbItem as BreadcrumbItemType } from '@/types';

type PageProps = {
  auth: Auth;
};

export function AppSidebarHeader({
  breadcrumbs = [],
}: {
  breadcrumbs?: BreadcrumbItemType[];
}) {
  const { url } = usePage();
  const { auth } = usePage<PageProps>().props;
  const role = url.includes('/admin/') ? 'admin' : 'member';
  const user = auth?.user || dummyUser;
  const getInitials = useInitials();

  // Get the Active Project (dummyProject for now)
  const activeProject = projectDummyData[0];

  return (
    <header className="border-border bg-white sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-3 border-b px-8 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-10">
      {/* LEFT SIDE: Sidebar Toggle & Breadcrumbs */}
      <div className="flex items-center gap-3 min-w-0">
        {/* Active Wedding Project Badge (Hidden on narrow mobile) */}
        {activeProject && (
          <div className="hidden md:flex items-center gap-1.5 rounded-full border border-rose-500/20 bg-rose-500/5 px-3 py-1 text-xs text-rose-600 dark:text-rose-400">
            <Heart className="size-3.5 fill-rose-500/30" />
            <span className="font-semibold truncate max-w-37.5">{activeProject.wedding_name}</span>
            <span className="text-muted-foreground text-[10px]">• {activeProject.wedding_date}</span>
          </div>
        )}
      </div>

      {/* RIGHT SIDE: Notification + Theme + User Profile */}
      <div className="flex items-center gap-2 sm:gap-3">
        {/* Theme Toggle (Dark / Light Mode) */}
        {/* <ThemeToggle /> */}
        {/* Notification Dropdown Button */}
        <NotificationDropdown />
        <Separator orientation="vertical" className="h-5 bg-border/80" />
        {/* User Profile: Avatar & Dropdown Menu */}
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button
              className="flex items-center gap-2 rounded-full p-1 hover:bg-muted/60 transition-colors cursor-pointer outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
              data-test="header-user-button"
            >
              {/* User Avatar */}
              <Avatar className="size-8 rounded-full border border-border text-white">
                <AvatarImage src={user.avatar} alt={user.name} />
                <AvatarFallback className="text-xs font-semibold bg-primary text-primary-foreground">
                  {getInitials(user.name)}
                </AvatarFallback>
              </Avatar>
              {/* User Name and Role (Desktop) */}
              <div className="hidden md:flex flex-col text-left leading-tight text-white">
                <span className="text-sm font-semibold text-foreground truncate max-w-27.5">
                  {user.name}
                </span>
                <span className="text-xs text-muted-foreground capitalize">
                  {role || 'Member'}
                </span>
              </div>
            </button>
          </DropdownMenuTrigger>
          {/* User Dropdown Menu */}
          <DropdownMenuContent
            align="end"
            className="w-56 rounded-xl shadow-lg"
          >
            {/* User Dropdown Menu Content */}
            <UserMenuContent user={user} />
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
  );
}