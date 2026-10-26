import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PlaceholderPattern } from '@/components/ui/placeholder-pattern';
import { dashboard } from '@/routes';
import { show as weddingShow } from '@/routes/weddings';
import { index as checklistIndex } from '@/routes/weddings/checklists';
import { index as taskIndex } from '@/routes/weddings/tasks';
import type { WeddingContext } from '@/types/project/checklist-task';

type MembershipSummary = { membershipId: number; wedding: WeddingContext };
type Props = {
    wedding?: WeddingContext;
    accessibleWeddings?: MembershipSummary[];
    invitedWeddings?: MembershipSummary[];
};

export default function Dashboard({
    wedding,
    accessibleWeddings,
    invitedWeddings,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                {wedding && (
                    <div className="border-border bg-card space-y-3 rounded-xl border p-5">
                        <h1 className="text-2xl font-semibold">
                            {wedding.wedding_name}
                        </h1>
                        <div className="flex flex-wrap gap-3">
                            <Button asChild>
                                <Link href={checklistIndex(wedding.id)}>
                                    Checklist Management
                                </Link>
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={taskIndex(wedding.id)}>
                                    Task Management
                                </Link>
                            </Button>
                        </div>
                    </div>
                )}
                {(accessibleWeddings ?? invitedWeddings)?.map((membership) => (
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

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
