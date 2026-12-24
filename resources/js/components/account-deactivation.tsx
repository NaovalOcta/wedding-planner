import { Form, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import Heading from '@/components/heading';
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
import { deactivate } from '@/routes/account';
import { redirect } from '@/routes/auth/google/sensitive';

export default function AccountDeactivation({
    hasLocalPassword,
}: {
    hasLocalPassword: boolean;
}) {
    const [open, setOpen] = useState(false);
    const passwordInput = useRef<HTMLInputElement>(null);
    const busy = useRef(false);
    const serverErrors = usePage().props.errors;
    return (
        <div className="border-border space-y-6 border-t pt-6">
            <Heading
                variant="small"
                title="Deactivate account"
                description="Disable access with a 30-day recovery window before automatic permanent deletion"
            />
            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4">
                <p className="text-sm text-red-600">
                    Deactivation disables normal account access. You can
                    reactivate your account within 30 days. If it remains
                    deactivated after the deadline, the system will attempt
                    permanent deletion automatically. Processing may take place
                    later depending on scheduler availability.
                </p>
                <p className="text-sm text-red-600">
                    Owned Weddings and their collaborative data will also be
                    permanently deleted. Other members keep their personal
                    accounts, but lose access and contributions to those
                    Weddings.
                </p>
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
                            className="text-red-600"
                        >
                            Deactivate account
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
                        <DialogTitle>Deactivate your account?</DialogTitle>
                        <DialogDescription>
                            After the 30-day recovery window, your account and
                            owned Weddings will be processed for permanent
                            deletion automatically.{' '}
                            {hasLocalPassword
                                ? 'Enter your password to confirm deactivation.'
                                : 'Confirm your linked Google identity, return to Profile, then explicitly submit deactivation.'}
                        </DialogDescription>
                        <Form
                            {...deactivate.form()}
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
                            resetOnSuccess
                            resetOnError={['password']}
                            onError={() => passwordInput.current?.focus()}
                            className="space-y-6"
                        >
                            {({ errors, processing, resetAndClearErrors }) => (
                                <>
                                    {hasLocalPassword ? (
                                        <div className="grid gap-2">
                                            <Label htmlFor="deactivation-password">
                                                Password
                                            </Label>
                                            <PasswordInput
                                                ref={passwordInput}
                                                id="deactivation-password"
                                                name="password"
                                                required
                                                autoComplete="current-password"
                                                placeholder="Password"
                                            />
                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            asChild
                                        >
                                            <a href={redirect.url()}>
                                                Confirm Google identity
                                            </a>
                                        </Button>
                                    )}
                                    <InputError
                                        message={
                                            errors.account ??
                                            serverErrors.account
                                        }
                                    />
                                    <DialogFooter>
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
                                            data-test="confirm-deactivate-account-button"
                                        >
                                            {processing && <Spinner />}
                                            Deactivate account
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
