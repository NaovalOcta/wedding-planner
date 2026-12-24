import { Form, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AccountStatusMessage from '@/components/account-status-message';
import GoogleLogo from '@/components/google-logo';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAccountRequestFeedback } from '@/hooks/use-account-request-feedback';
import { link, unlink } from '@/routes/security/google';
import { navigationQuery } from '@/types/navigation';
import type { GoogleConnectedAccount } from '@/types/settings';

function RequestFeedback({
    failure,
    cooldownActive,
}: {
    failure: ReturnType<typeof useAccountRequestFeedback>['failure'];
    cooldownActive: boolean;
}) {
    return (
        <>
            {failure && (
                <AccountStatusMessage
                    message={failure.message}
                    className="text-sm text-red-600"
                />
            )}
            {failure?.unknownOutcome && (
                <p className="text-muted-foreground text-sm">
                    Reload Security settings to check whether the change was
                    completed before trying again.
                </p>
            )}
            {cooldownActive && (
                <p role="status" className="text-sm">
                    Wait until the server cooldown ends before trying again.
                </p>
            )}
        </>
    );
}

export function GoogleLinkForm({
    onCancel,
    onSuccess,
}: {
    onCancel: () => void;
    onSuccess: () => void;
}) {
    const feedback = useAccountRequestFeedback();
    const passwordInput = useRef<HTMLInputElement>(null);
    const navigationContext = usePage().props.navigationContext;

    return (
        <Form
            {...link.form({ query: navigationQuery(navigationContext) })}
            errorBag="googleLink"
            options={{ preserveScroll: true }}
            onBefore={feedback.start}
            onFinish={feedback.finish}
            resetOnError={['current_password']}
            onSuccess={onSuccess}
            onError={(errors) => {
                if (errors.current_password) {
                    passwordInput.current?.focus();
                }
            }}
            className="space-y-4"
        >
            {({ errors, processing, resetAndClearErrors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="google-link-current-password">
                            Current password
                        </Label>
                        <PasswordInput
                            id="google-link-current-password"
                            ref={passwordInput}
                            name="current_password"
                            required
                            autoComplete="current-password"
                            placeholder="Current password"
                            aria-invalid={
                                errors.current_password ? true : undefined
                            }
                            aria-describedby={
                                errors.current_password
                                    ? 'google-link-password-error'
                                    : undefined
                            }
                        />
                        <InputError
                            id="google-link-password-error"
                            message={errors.current_password}
                        />
                    </div>
                    <InputError role="alert" message={errors.google_link} />
                    <RequestFeedback
                        failure={feedback.failure}
                        cooldownActive={feedback.cooldownActive}
                    />
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                resetAndClearErrors();
                                onCancel();
                            }}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                feedback.cooldownActive ||
                                feedback.failure?.unknownOutcome === true
                            }
                        >
                            {processing && <Spinner />}
                            Continue to Google
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

export function GoogleUnlinkForm({
    onCancel,
    onSuccess,
}: {
    onCancel: () => void;
    onSuccess: () => void;
}) {
    const feedback = useAccountRequestFeedback();
    const passwordInput = useRef<HTMLInputElement>(null);
    const navigationContext = usePage().props.navigationContext;

    return (
        <Form
            {...unlink.form({ query: navigationQuery(navigationContext) })}
            errorBag="googleUnlink"
            options={{ preserveScroll: true }}
            onBefore={feedback.start}
            onFinish={feedback.finish}
            resetOnError={['current_password']}
            onSuccess={onSuccess}
            onError={(errors) => {
                if (errors.current_password) {
                    passwordInput.current?.focus();
                }
            }}
            className="space-y-4"
        >
            {({ errors, processing, resetAndClearErrors }) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="google-unlink-current-password">
                            Current password
                        </Label>
                        <PasswordInput
                            id="google-unlink-current-password"
                            ref={passwordInput}
                            name="current_password"
                            required
                            autoComplete="current-password"
                            placeholder="Current password"
                            aria-invalid={
                                errors.current_password ? true : undefined
                            }
                            aria-describedby={
                                errors.current_password
                                    ? 'google-unlink-password-error'
                                    : undefined
                            }
                        />
                        <InputError
                            id="google-unlink-password-error"
                            message={errors.current_password}
                        />
                    </div>
                    <InputError role="alert" message={errors.google_unlink} />
                    <RequestFeedback
                        failure={feedback.failure}
                        cooldownActive={feedback.cooldownActive}
                    />
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                resetAndClearErrors();
                                onCancel();
                            }}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={
                                processing ||
                                feedback.cooldownActive ||
                                feedback.failure?.unknownOutcome === true
                            }
                        >
                            {processing && <Spinner />}
                            Unlink
                        </Button>
                    </DialogFooter>
                </>
            )}
        </Form>
    );
}

function LinkGoogleDialog() {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline">Link</Button>
            </DialogTrigger>
            {open && (
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Connect Google account</DialogTitle>
                        <DialogDescription>
                            Confirm your current password to continue to Google.
                            Other sessions will be signed out if connection
                            succeeds.
                        </DialogDescription>
                    </DialogHeader>
                    <GoogleLinkForm
                        onCancel={() => setOpen(false)}
                        onSuccess={() => setOpen(false)}
                    />
                </DialogContent>
            )}
        </Dialog>
    );
}

function UnlinkGoogleDialog() {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="destructive">Unlink</Button>
            </DialogTrigger>
            {open && (
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Disconnect Google account</DialogTitle>
                        <DialogDescription>
                            Your password login remains and Google login will no
                            longer access this account. Other sessions will be
                            signed out.
                        </DialogDescription>
                    </DialogHeader>
                    <GoogleUnlinkForm
                        onCancel={() => setOpen(false)}
                        onSuccess={() => setOpen(false)}
                    />
                </DialogContent>
            )}
        </Dialog>
    );
}

export default function ConnectedAccounts({
    google,
}: {
    google: GoogleConnectedAccount;
}) {
    return (
        <section
            aria-labelledby="connected-accounts-heading"
            className="space-y-4 border-t pt-5"
        >
            <div>
                <h2
                    id="connected-accounts-heading"
                    className="text-base font-medium"
                >
                    Connected accounts
                </h2>
                <p className="text-muted-foreground text-sm">
                    Manage the accounts you can use to sign in.
                </p>
            </div>
            <div className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex min-w-0 items-start gap-3">
                    <GoogleLogo className="mt-0.5 size-6 shrink-0" />
                    <div className="min-w-0">
                        <p className="font-medium">Google</p>
                        <p className="text-muted-foreground text-sm break-words">
                            {google.connected
                                ? (google.email ?? 'Google email unavailable')
                                : 'Not connected'}
                        </p>
                        {google.connected && (
                            <p className="text-sm font-medium text-green-700">
                                Connected
                            </p>
                        )}
                    </div>
                </div>
                <div className="flex shrink-0 flex-col gap-2 sm:items-end">
                    {!google.connected && google.canLink && (
                        <LinkGoogleDialog />
                    )}
                    {google.connected && google.canUnlink && (
                        <UnlinkGoogleDialog />
                    )}
                    {google.connected &&
                        !google.canUnlink &&
                        google.unlinkBlockedReason ===
                            'local_password_required' && (
                            <>
                                <Button variant="outline" disabled>
                                    Unlink
                                </Button>
                                <p className="text-muted-foreground max-w-60 text-sm">
                                    Set a local password above before
                                    disconnecting Google.
                                </p>
                            </>
                        )}
                </div>
            </div>
        </section>
    );
}
