import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/project/app-logo-icon';
import { login as auth_login, member_login as auth_member_login } from '@/routes/auth';
import type { AuthLayoutProps } from '@/types';
import TextLink from '@/components/text-link';

export default function AuthSimpleLayout({
  children,
  title,
  description,
}: AuthLayoutProps) {
  const { url } = usePage();

  return (
    <div className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-9">
      <div className={`w-full ${window.location.href.endsWith('/register') ? 'max-w-lg' : 'max-w-md'}`}>
        <div className="p-3 sm:p-10 flex flex-col gap-10 rounded-lg border-2 border-border bg-card">
          <div className="flex flex-col items-center gap-4">
            <Link
              href={auth_login()}
              className="flex flex-col items-center gap-2 font-medium"
            >
              <div className="mt-2 mb-8 flex h-9 w-9 items-center justify-center rounded-md">
                <AppLogoIcon size="md" className="size-9 fill-current text-foreground dark:text-white" />
              </div>
              <span className="sr-only">{title}</span>
            </Link>

            <div className="text-center">
              <h1 className="text-xl font-medium">{title}</h1>
              <p className="text-muted-foreground text-center text-sm">
                {description}
              </p>
            </div>
          </div>
          {children}
        </div>
        {url.endsWith('/login') &&
          <div className="mt-3 text-muted-foreground text-center text-sm">
            Invited as a Member? {' '}
            <TextLink href={auth_member_login()} tabIndex={6}>
              Sign In as Member
            </TextLink>
          </div>
        }
      </div>
    </div>
  );
}
