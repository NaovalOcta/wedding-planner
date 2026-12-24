import { Head } from '@inertiajs/react';
import DeleteUser from '@/components/delete-user';

export default function PermanentAccountDeletion({
    requiresGoogleReauthentication,
}: {
    requiresGoogleReauthentication: boolean;
}) {
    return (
        <>
            <Head title="Permanent account deletion" />
            <p className="text-muted-foreground mb-4 text-sm">
                Your account is awaiting automatic permanent deletion. This
                manual fallback is optional and requires explicit confirmation.
                Deletion also removes owned Weddings and their collaborative
                data; other members keep their personal accounts. The scheduler
                may delete your account before this request completes, in which
                case your session will no longer be valid.
            </p>
            <DeleteUser
                requiresGoogleReauthentication={requiresGoogleReauthentication}
            />
        </>
    );
}
PermanentAccountDeletion.layout = {
    title: 'Permanent account deletion',
    description:
        'The recovery window has ended. Automatic deletion is pending; this page provides a guarded manual fallback.',
};
