import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/account/reactivate';
import { redirect } from '@/routes/auth/google/sensitive';

type Props = {
    canReactivate: boolean;
    canPermanentlyDelete: boolean;
    requiresGoogleReauthentication: boolean;
    status?: string;
};

export default function ReactivateAccount({
    canReactivate,
    canPermanentlyDelete,
    requiresGoogleReauthentication,
    status,
}: Props) {
    const serverErrors = usePage().props.errors;
    return (
        <>
            <Head title="Reactivate account" />
            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
            <Form {...store.form()} className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <InputError
                            message={errors.account ?? serverErrors.account}
                        />
                        {canReactivate ? (
                            <Button
                                type="submit"
                                disabled={processing}
                                className="mt-4 w-full"
                            >
                                {processing && <Spinner />}
                                Reactivate account
                            </Button>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                {canPermanentlyDelete
                                    ? 'The reactivation window has ended.'
                                    : 'This account cannot be reactivated.'}
                            </p>
                        )}
                        {requiresGoogleReauthentication && (
                            <Button
                                variant="outline"
                                className="w-full"
                                asChild
                            >
                                <a href={redirect.url()}>
                                    Confirm Google identity
                                </a>
                            </Button>
                        )}
                        <TextLink
                            href={logout()}
                            as="button"
                            className="mx-auto block text-sm"
                        >
                            Log out
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

ReactivateAccount.layout = {
    title: 'Reactivate account',
    description: 'Your account is deactivated.',
};
