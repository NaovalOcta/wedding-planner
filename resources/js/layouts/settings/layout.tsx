import React from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as profile_edit } from '@/routes/settings/profile';
import { edit as appearance_edit } from '@/routes/settings/appearance';
import { usePage, Link } from '@inertiajs/react';
import { cn, toUrl } from '@/lib/utils';
import AppLayout from '@/layouts/app-layout';
import WeddingProjectLayout from '@/layouts/wedding-project-layout';
import type { PropsWithChildren } from 'react';
import type { NavItem } from '@/types';
import { Palette, User } from 'lucide-react';

type SettingsLayoutProps = PropsWithChildren & {
  sidebarNavItems: NavItem[];
}

export default function MainSettingsLayout({ children }: SettingsLayoutProps) {
  const { url } = usePage();
  const isManageInvitedProject = url.includes('invited-projects');
  // Choose Layout (AppLayout / WeddingProjectLayout)
  const MainLayout = isManageInvitedProject ? WeddingProjectLayout : AppLayout;
  // Choose Page Navigation (manage-project / dashboard)
<<<<<<< HEAD
<<<<<<< HEAD
=======
<<<<<<< HEAD
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
  const pageParam = isManageProject ? 'manage-project' : 'project';
=======
  const pageParam = isManageInvitedProject ? 'invited-projects' : 'dashboard';
>>>>>>> ab3defc87a1f702f4df7251becd7d68aefd8d1d4
<<<<<<< HEAD
=======
=======
  const pageParam = isManageInvitedProject ? 'invited-projects' : 'dashboard';
>>>>>>> feature/frontend/project_dashboard
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
  // Nav Items for setting sidebar
  const sidebarNavItems: NavItem[] = [
    {
      title: 'Profile',
      href: profile_edit({ page: pageParam }),
      icon: User,
    },
    // {
    //   title: 'Appearance',
    //   href: appearance_edit({ page: pageParam }),
    //   icon: Palette,
    // }
  ];

  return (
    <MainLayout>
      <SettingsLayout sidebarNavItems={sidebarNavItems}>
        {children}
      </SettingsLayout>
    </MainLayout>
  );
}

function SettingsLayout({ children, sidebarNavItems }: SettingsLayoutProps) {
  const { isCurrentOrParentUrl } = useCurrentUrl();

  return (
    <div className="h-screen w-full flex flex-col lg:flex-row overflow-hidden bg-white">
      {/* Settings Navigation */}
      <div className="w-full lg:w-70 shrink-0 p-4 lg:p-7 bg-white border-b lg:border-b-0 lg:border-r-2 border-border shadow-xs">
        {/* Header Settings */}
        <div className="mb-4 lg:mb-6">
          <Heading
            title="Settings"
            description="Configure your preferences here"
          />
        </div>
        <aside>
          <nav className="flex flex-row lg:flex-col overflow-x-auto no-scrollbar space-x-2 lg:space-x-0 lg:space-y-1 pb-1 lg:pb-0">
            {sidebarNavItems.map((item, index) => (
              <Button
                key={`${toUrl(item.href)}-${index}`}
                size="sm"
                variant="ghost"
                asChild
                className={cn('whitespace-nowrap justify-start lg:w-full', {
                  'bg-accent text-white hover:bg-accent hover:text-white': isCurrentOrParentUrl(item.href),
                })}
              >
                <Link href={item.href}>
                  {item.icon && (
                    <item.icon className="h-4 w-4 mr-2 shrink-0" />
                  )}
                  {item.title}
                </Link>
              </Button>
            ))}
          </nav>
        </aside>
      </div>
      {/* Settings Content Page */}
      <section className="flex-1 w-full h-full overflow-y-auto p-0 md:p-10 bg-background  ">
        {children}
      </section>
    </div>
  );
}