import { Link, router, usePage } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit as profile_edit } from '@/routes/settings/profile';
import type { User } from '@/types';
import { manage_project } from '@/routes/admin';

type Props = {
  user: User;
};

export function UserMenuContent({ user }: Props) {
  const { url } = usePage();
  const isManageInvitedProject = url.includes('invited-projects');
  const cleanup = useMobileNavigation();

  const handleLogout = () => {
    cleanup();
    router.flushAll();
  };

  return (
    <>
      <DropdownMenuLabel className="p-0 font-normal">
        <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
          <UserInfo user={user} showEmail={true} />
        </div>
      </DropdownMenuLabel>
      <DropdownMenuSeparator />
      <DropdownMenuGroup>
        <DropdownMenuItem asChild>
          <Link
            className="block w-full cursor-pointer"
<<<<<<< HEAD
<<<<<<< HEAD
=======
<<<<<<< HEAD
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
            href={profile_edit({ page: isManageProject ? "manage-project" : "project" })}
=======
            href={profile_edit({ page: isManageInvitedProject ? "invited-projects" : "dashboard" })}
>>>>>>> ab3defc87a1f702f4df7251becd7d68aefd8d1d4
<<<<<<< HEAD
=======
=======
            href={profile_edit({ page: isManageInvitedProject ? "invited-projects" : "dashboard" })}
>>>>>>> feature/frontend/project_dashboard
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
            prefetch
            onClick={cleanup}
          >
            <Settings className="mr-2 focus:text-white" />
            Settings
          </Link>
        </DropdownMenuItem>
      </DropdownMenuGroup>
      <DropdownMenuSeparator />
      <DropdownMenuItem className="hover:bg-red-100 hover:text-red-600" asChild>
        <Link
          className="block w-full cursor-pointer "
          href={logout()}
          as="button"
          onClick={handleLogout}
          data-test="logout-button"
        >
          <LogOut className="mr-2 focus:text-white" />
          Log out
        </Link>
      </DropdownMenuItem>
    </>
  );
}
