// Components
import { Head, Link, router } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { auth_login, logout } from '@/routes';
import { ButtonLink } from '@/components/debug_ui/button-link';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { LogOut } from 'lucide-react';

export default function RoleSelection({ status }: { status?: string }) {
  const cleanup = useMobileNavigation();

  const handleLogout = () => {
    cleanup();
    router.flushAll();
  };

  return (
    <>
      <Head title="Role Selection" />
      {status && (
        <div className="text-center text-sm font-medium text-green-600">
          {status}
        </div>
      )}
      <div>
        <div className="gap-5 flex flex-col sm:flex-row items-center">
          <ButtonLink href={""} className="w-full">Admin Account</ButtonLink>
          <ButtonLink href={""} className="w-full">Member Account</ButtonLink>
        </div>
        <div className="mt-2 text-muted-foreground space-x-1 text-center text-sm">
          <span>Don't want to choose?</span>
          <TextLink
            className="cursor-pointer"
            href={logout()}
            as="button"
            onClick={handleLogout}
            data-test="logout-button"
          >
            Log out
          </TextLink>
        </div>
      </div>
    </>
  );
}

RoleSelection.layout = {
  title: 'Select your role',
  description: 'Choose the role that best suits your needs',
};
