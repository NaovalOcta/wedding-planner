import { Form, Head, Link, usePage } from '@inertiajs/react';
import AccountStatusMessage from '@/components/account-status-message';
import { useAccountRequestFeedback } from '@/hooks/use-account-request-feedback';
import { useRef } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import ConnectedAccounts from '@/components/settings/connected-accounts';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';
import { googleConfirmation, store, update } from '@/routes/user-password';
import { navigationQuery } from '@/types/navigation';
import type { SecuritySettingsProps } from '@/types/settings';

export default function Security(props: SecuritySettingsProps) {
    const navigationContext = usePage().props.navigationContext;
    const feedback = useAccountRequestFeedback();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const serverErrors = usePage().props.errors;
    const canSubmit =
        !feedback.failure?.unknownOutcome &&
        !feedback.cooldownActive &&
        (props.hasLocalPassword ||
            (props.canSetLocalPassword &&
                props.firstLocalPasswordConfirmationReady));

    return (
        <>
            <Head title="Security settings" />
            <h1 className="sr-only">Security settings</h1>
            <div className="bg-background h-full space-y-6 p-0 md:p-6">
                <div className="md:border-border mx-auto max-w-2xl space-y-5 bg-white p-6 shadow-xs md:rounded-lg md:border md:p-10">
                    <Heading
                        variant="small"
                        title={
                            props.hasLocalPassword
                                ? 'Update password'
                                : 'Set first local password'
                        }
                        description={
                            props.hasLocalPassword
                                ? 'Ensure your account is using a long, random password to stay secure'
                                : 'Confirm your linked Google account before adding a password'
                        }
                    />
                    {props.status && (
                        <p
                            role="status"
                            className="text-sm whitespace-pre-line"
                        >
                            {props.status}
                        </p>
                    )}
                    <InputError
                        role="alert"
                        message={serverErrors.google_link}
                    />
                    <InputError message={serverErrors.account} />
                    {feedback.failure && (
                        <AccountStatusMessage
                            message={feedback.failure.message}
                            className="text-sm text-red-600"
                        />
                    )}
                    {feedback.failure?.unknownOutcome && (
                        <Button variant="outline" asChild>
                            <Link
                                href={edit({
                                    query: navigationQuery(navigationContext),
                                })}
                            >
                                Reload Security settings
                            </Link>
                        </Button>
                    )}
                    {feedback.cooldownActive && (
                        <p role="status" className="text-sm">
                            Tunggu hingga jeda server selesai sebelum mencoba
                            kembali.
                        </p>
                    )}
                    {!props.hasLocalPassword && props.canSetLocalPassword && (
                        <div className="space-y-3">
                            <Button variant="outline" asChild>
                                <a href={googleConfirmation.url()}>
                                    Confirm Google identity
                                </a>
                            </Button>
                            {props.firstLocalPasswordConfirmationReady && (
                                <p role="status" className="text-sm">
                                    Google identity confirmed. Submit your new
                                    password before the confirmation expires.
                                </p>
                            )}
                        </div>
                    )}
                    {!props.hasLocalPassword && !props.canSetLocalPassword ? (
                        <p className="text-muted-foreground text-sm">
                            A local password cannot be added to this account.
                        </p>
                    ) : (
                        <Form
                            {...(props.hasLocalPassword
                                ? update.form()
                                : store.form())}
                            options={{ preserveScroll: true }}
                            onBefore={feedback.start}
                            onFinish={feedback.finish}
                            resetOnError={[
                                'password',
                                'password_confirmation',
                                'current_password',
                            ]}
                            resetOnSuccess
                            onError={(errors) => {
                                if (errors.password) {
                                    passwordInput.current?.focus();
                                }
                                if (errors.current_password) {
                                    currentPasswordInput.current?.focus();
                                }
                            }}
                            className="space-y-6"
                        >
                            {({ errors, processing }) => (
                                <>
                                    {props.hasLocalPassword && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="current_password">
                                                Current password
                                            </Label>
                                            <PasswordInput
                                                id="current_password"
                                                ref={currentPasswordInput}
                                                name="current_password"
                                                required
                                                className="mt-1 block w-full"
                                                autoComplete="current-password"
                                                placeholder="Current password"
                                            />
                                            <InputError
                                                message={
                                                    errors.current_password
                                                }
                                            />
                                        </div>
                                    )}
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            New password
                                        </Label>
                                        <PasswordInput
                                            id="password"
                                            ref={passwordInput}
                                            name="password"
                                            required
                                            disabled={!canSubmit}
                                            className="mt-1 block w-full"
                                            autoComplete="new-password"
                                            placeholder="New password"
                                            passwordrules={props.passwordRules}
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            Confirm password
                                        </Label>
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            disabled={!canSubmit}
                                            className="mt-1 block w-full"
                                            autoComplete="new-password"
                                            placeholder="Confirm password"
                                            passwordrules={props.passwordRules}
                                        />
                                        <InputError
                                            message={
                                                errors.password_confirmation
                                            }
                                        />
                                    </div>
                                    <InputError message={errors.account} />
                                    <div className="flex items-center gap-4">
                                        <Button
                                            disabled={processing || !canSubmit}
                                            data-test="update-password-button"
                                        >
                                            {processing && <Spinner />}Save
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    )}
                    <ConnectedAccounts
                        google={props.connectedAccounts.google}
                    />
                </div>
            </div>
        </>
    );
}
Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit({ query: { nav_origin: 'account' } }),
        },
    ],
};
