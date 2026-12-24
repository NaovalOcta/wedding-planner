import type { PropsWithChildren } from 'react';

export default function GuestInvitationLayout({ children }: PropsWithChildren) {
    return (
        <main aria-label="Undangan pernikahan" className="bg-background text-foreground min-h-svh px-4 py-8 sm:px-6 sm:py-14">
            <div className="mx-auto max-w-xl space-y-6">{children}</div>
        </main>
    );
}
