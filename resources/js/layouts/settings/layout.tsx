import { Link, usePage } from '@inertiajs/react';
import { Lock, User } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import '../../../css/settings.css';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';
import { navigationQuery } from '@/types/navigation';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const context = usePage().props.navigationContext;
    const options = { query: navigationQuery(context) };
    const sidebarNavItems = [
        { title: 'Profile', href: profileEdit(options), icon: User },
        { title: 'Security', href: securityEdit(options), icon: Lock },
    ];
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="settings-presentation flex h-screen w-full flex-col overflow-hidden bg-white lg:flex-row">
            <div className="border-border w-full shrink-0 border-b bg-white p-4 shadow-xs lg:w-70 lg:border-r-2 lg:border-b-0 lg:p-7">
                <div className="mb-4 lg:mb-6">
                    <Heading
                        title="Settings"
                        description="Configure your preferences here"
                    />
                </div>
                <aside>
                    <nav
                        aria-label="Settings"
                        className="no-scrollbar flex flex-row space-x-2 overflow-x-auto pb-1 lg:flex-col lg:space-y-1 lg:space-x-0 lg:pb-0"
                    >
                        {sidebarNavItems.map((item) => (
                            <Button
                                key={toUrl(item.href)}
                                size="sm"
                                variant="ghost"
                                asChild
                                data-settings-nav
                                className={cn(
                                    'text-foreground hover:bg-sidebar-accent justify-start whitespace-nowrap lg:w-full',
                                    {
                                        'bg-accent hover:bg-accent text-white hover:text-white':
                                            isCurrentOrParentUrl(toUrl(item.href).split('?')[0]),
                                    },
                                )}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="mr-2 h-4 w-4 shrink-0" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>
            </div>
            <section className="bg-background h-full w-full flex-1 overflow-y-auto p-0 md:p-10">
                {children}
            </section>
        </div>
    );
}
