import { Head, Link, router, setLayoutProps } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PlaceholderPattern } from '@/components/ui/placeholder-pattern';
import { dashboard, logout } from '@/routes';
import { index as invitedIndex } from '@/routes/invited-projects';
import { show as weddingShow } from '@/routes/weddings';
import type { WeddingContext } from '@/types/project/checklist-task';

type MembershipSummary = { membershipId: number; wedding: WeddingContext };

type Props = {
    wedding?: WeddingContext;
    invitedWeddings?: MembershipSummary[];
    navigationRecovery?: boolean;
};

export default function Dashboard({
    wedding,
    invitedWeddings,
    navigationRecovery,
}: Props) {
    setLayoutProps({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: wedding
                    ? weddingShow(wedding.id)
                    : invitedWeddings
                      ? invitedIndex()
                      : dashboard(),
            },
        ],
    });

    if (wedding) {
        return <Head title="Dashboard" />;
    }

    if (navigationRecovery) {
        return (
            <>
                <Head title="Masuk ulang" />
                <div className="mx-auto w-full max-w-xl space-y-4 p-4 sm:p-8">
                    <h1 className="text-2xl font-semibold">
                        Silakan masuk ulang
                    </h1>
                    <p className="text-muted-foreground">
                        Konteks navigasi sesi Anda perlu diperbarui. Masuk
                        kembali melalui pilihan Owner atau Member untuk
                        melanjutkan.
                    </p>
                    <Button asChild>
                        <Link
                            href={logout()}
                            as="button"
                            onClick={() => router.flushAll()}
                        >
                            Keluar dan masuk ulang
                        </Link>
                    </Button>
                </div>
            </>
        );
    }

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {invitedWeddings?.map((membership) => (
                    <Link
                        key={membership.membershipId}
                        className="border-border bg-card hover:text-accent rounded-xl border p-5"
                        href={weddingShow(membership.wedding.id)}
                    >
                        {membership.wedding.wedding_name}
                    </Link>
                ))}
                <div className="grid auto-rows-min gap-4 md:grid-cols-3">
                    <div className="border-sidebar-border/70 dark:border-sidebar-border relative aspect-video overflow-hidden rounded-xl border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border relative aspect-video overflow-hidden rounded-xl border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                    <div className="border-sidebar-border/70 dark:border-sidebar-border relative aspect-video overflow-hidden rounded-xl border">
                        <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                    </div>
                </div>
                <div className="border-sidebar-border/70 dark:border-sidebar-border relative min-h-[100vh] flex-1 overflow-hidden rounded-xl border md:min-h-min">
                    <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
                </div>
            </div>
        </>
    );
}
