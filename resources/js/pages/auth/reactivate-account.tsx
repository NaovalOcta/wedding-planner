import { Form, Head, Link, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { show as permanentDeletion } from '@/routes/account/permanent-deletion';
import { store } from '@/routes/account/reactivate';
import { redirect } from '@/routes/auth/google/sensitive';
import { edit as profileEdit } from '@/routes/profile';
import type { Auth } from '@/types';

type Props = {
    canReactivate: boolean;
    canPermanentlyDelete: boolean;
    requiresGoogleReauthentication: boolean;
    reactivationDeadline?: string | null;
    status?: string;
};

export default function ReactivateAccount({
    canReactivate,
    canPermanentlyDelete,
    requiresGoogleReauthentication,
    reactivationDeadline,
    status,
}: Props) {
    const { auth, errors: serverErrors } = usePage<{ auth: Auth }>().props;
    const isActive = auth.user?.account_status === 'active';
    return (
        <>
            <Head
                title={isActive ? 'Account confirmation' : 'Reactivate account'}
            />
            {status && (
                <div
                    role="status"
                    className="mb-4 text-center text-sm font-medium whitespace-pre-line text-green-600"
                >
                    {status}
                </div>
            )}
            <InputError message={serverErrors.account} />
            {isActive ? (
                <div className="space-y-4 text-center">
                    <p className="text-sm">
                        Return to Profile to continue. Deactivation requires a
                        separate, explicit submission.
                    </p>
                    <Button asChild>
                        <Link href={profileEdit()}>Return to Profile</Link>
                    </Button>
                </div>
            ) : (
                <Form {...store.form()} className="space-y-6 text-center">
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.account} />
                            {canReactivate ? (
                                <>
                                    <p className="text-muted-foreground text-sm">
                                        Your account is deactivated.
                                        Reactivation is available through the
                                        recovery deadline
                                        {reactivationDeadline && (
                                            <>
                                                {' at '}
                                                <time
                                                    dateTime={
                                                        reactivationDeadline
                                                    }
                                                >
                                                    {new Date(
                                                        reactivationDeadline,
                                                    ).toLocaleString('en-GB', {
                                                        timeZone: 'UTC',
                                                        dateStyle: 'medium',
                                                        timeStyle: 'short',
                                                    })}{' '}
                                                    UTC
                                                </time>
                                            </>
                                        )}
                                        . If it remains deactivated after the
                                        deadline, automatic permanent deletion
                                        will be attempted.
                                    </p>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="mt-4 w-full"
                                    >
                                        {processing && <Spinner />}Reactivate
                                        account
                                    </Button>
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    {canPermanentlyDelete
                                        ? 'The recovery window has ended. Your account still exists and is awaiting permanent deletion. Automatic processing does not require a manual deletion request. You may use the manual fallback below.'
                                        : 'This account cannot be reactivated.'}
                                </p>
                            )}
                            {requiresGoogleReauthentication && (
                                <Button
                                    variant="outline"
                                    asChild
                                    className="w-full"
                                >
                                    <a href={redirect.url()}>
                                        Confirm Google identity
                                    </a>
                                </Button>
                            )}
                            {canPermanentlyDelete && (
                                <Button
                                    variant="outline"
                                    asChild
                                    className="w-full"
                                >
                                    <Link href={permanentDeletion()}>
                                        Permanent account deletion (manual
                                        fallback)
                                    </Link>
                                </Button>
                            )}
                        </>
                    )}
                </Form>
            )}
            <TextLink
                href={logout()}
                as="button"
                className="mx-auto mt-6 block text-sm"
            >
                Log out
            </TextLink>
        </>
    );
}
ReactivateAccount.layout = {
    title: 'Account access',
    description: 'Review your account access and confirmation.',
};
