import { usePage } from '@inertiajs/react';
import { ChevronsUpDown } from 'lucide-react';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from '@/components/ui/sidebar';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { useIsMobile } from '@/hooks/use-mobile';
import type { Auth } from '@/types';
import { dummyUser } from '@/dummy_data/user';

type PageProps = {
  auth: Auth;
};

export function NavUser() {
  const { auth } = usePage<PageProps>().props;
  const { state } = useSidebar();
  const isMobile = useIsMobile();

  /**
   * TEST ONLY: UNCOMMENT IF BACKEND READY
   */
  // if (!auth.user) {
  //   return null;
  // }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <SidebarMenuButton
              size="lg"
              className="group p-2 shadow-xs rounded-full bg-card-secondary data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground cursor-pointer "
              data-test="sidebar-menu-button"
            >
              <UserInfo user={auth.user || dummyUser} />
              <ChevronsUpDown className="ml-auto size-4" />
            </SidebarMenuButton>
          </DropdownMenuTrigger>
          <DropdownMenuContent
            className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg "
            align="end"
            side={
              isMobile
                ? 'bottom'
                : state === 'collapsed'
                  ? 'left'
                  : 'bottom'
            }
          >
            <UserMenuContent user={auth.user || dummyUser} />
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  );
}
