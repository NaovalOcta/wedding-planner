import { Form, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import '../../css/settings.css';
import Heading from '@/components/heading';
import AccountStatusMessage from '@/components/account-status-message';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/account/permanent-deletion';
import { redirect } from '@/routes/auth/google/sensitive';

export default function DeleteUser({
    requiresGoogleReauthentication,
}: {
    requiresGoogleReauthentication: boolean;
}) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const busy = useRef(false);
    const [open, setOpen] = useState(false);
    const serverErrors = usePage().props.errors;
    return (
        <div className="settings-presentation space-y-6">
            <Heading
                variant="small"
                title="Delete account"
                description="Delete your account and all of its resources"
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        Please proceed with caution, this cannot be undone.
                    </p>
                </div>
                {serverErrors.account && (
                    <AccountStatusMessage
                        message={serverErrors.account}
                        className="text-sm text-red-600 dark:text-red-400"
                    />
                )}
                <Dialog
                    open={open}
                    onOpenChange={(value) => {
                        if (!busy.current) {
                            setOpen(value);
                        }
                    }}
                >
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="ghost"
                            data-settings-action
                            data-test="delete-user-button"
                        >
                            Delete account
                        </Button>
                    </DialogTrigger>
                    <DialogContent
                        className="settings-presentation"
                        onEscapeKeyDown={(event) => {
                            if (busy.current) {
                                event.preventDefault();
                            }
                        }}
                        onInteractOutside={(event) => {
                            if (busy.current) {
                                event.preventDefault();
                            }
                        }}
                    >
                        <DialogTitle>
                            Are you sure you want to delete your account?
                        </DialogTitle>
                        <DialogDescription>
                            Once your account is deleted, all of its resources
                            and data will also be permanently deleted. Confirm
                            below to permanently delete your account.
                        </DialogDescription>
                        <Form
                            {...destroy.form()}
                            options={{ preserveScroll: true }}
                            onBefore={() => {
                                if (busy.current) {
                                    return false;
                                }
                                busy.current = true;
                            }}
                            onFinish={() => {
                                busy.current = false;
                            }}
                            onError={() => passwordInput.current?.focus()}
                            resetOnSuccess
                            resetOnError={['password']}
                            className="space-y-6"
                        >
                            {({ resetAndClearErrors, processing, errors }) => (
                                <>
                                    {requiresGoogleReauthentication ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            asChild
                                        >
                                            <a href={redirect.url()}>
                                                Confirm Google identity
                                            </a>
                                        </Button>
                                    ) : (
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor="deletion-password"
                                                className="sr-only"
                                            >
                                                Password
                                            </Label>
                                            <PasswordInput
                                                id="deletion-password"
                                                name="password"
                                                ref={passwordInput}
                                                required
                                                placeholder="Password"
                                                autoComplete="current-password"
                                            />
                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>
                                    )}
                                    <label className="flex items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="confirm_permanent_deletion"
                                            value="1"
                                            required
                                        />
                                        I confirm permanent deletion of my
                                        account and its data.
                                    </label>
                                    <InputError
                                        message={
                                            errors.confirm_permanent_deletion
                                        }
                                    />
                                    {(errors.account ??
                                        serverErrors.account) && (
                                        <AccountStatusMessage
                                            message={
                                                errors.account ??
                                                serverErrors.account
                                            }
                                            className="text-sm text-red-600 dark:text-red-400"
                                        />
                                    )}
                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                disabled={processing}
                                                onClick={() =>
                                                    resetAndClearErrors()
                                                }
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            data-test="confirm-delete-user-button"
                                        >
                                            {processing && <Spinner />}Delete
                                            account
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
