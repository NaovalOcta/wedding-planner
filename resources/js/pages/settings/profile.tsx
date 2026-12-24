import { Form, Head, Link, usePage } from '@inertiajs/react';
import AccountDeactivation from '@/components/account-deactivation';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProfilePhotoControls from '@/components/profile-photo-controls';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit, update } from '@/routes/profile';
import { send } from '@/routes/verification';
import { navigationQuery } from '@/types/navigation';
import type { ProfileSettingsProps } from '@/types/settings';

export default function Profile({
    profile,
    mustVerifyEmail,
    status,
}: ProfileSettingsProps) {
    const contextQuery = navigationQuery(usePage().props.navigationContext);

    return (
        <>
            <Head title="Profile settings">
                <link
                    rel="stylesheet"
                    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css"
                />
            </Head>
            <h1 className="sr-only">Profile settings</h1>
            <div className="bg-background h-full space-y-6 p-0 md:p-6">
                <div className="md:border-border mx-auto max-w-2xl space-y-5 bg-white p-6 shadow-xs md:rounded-lg md:border md:p-10">
                    <Heading
                        variant="small"
                        title="Profile Information"
                        description="Update your personal information"
                    />
                    <ProfilePhotoControls
                        name={profile.name}
                        photoUrl={profile.profile_photo_url}
                        canRemovePhoto={profile.can_remove_profile_photo}
                        contextQuery={contextQuery}
                    />
                    <Form
                        {...update.form({ query: contextQuery })}
                        options={{ preserveScroll: true }}
                        className="space-y-5"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="mt-10 grid gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={profile.name}
                                        required
                                        autoComplete="name"
                                        placeholder="Full name"
                                        className="mt-1 block w-full"
                                    />
                                    <InputError
                                        message={errors.name}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="flex flex-col gap-5 xl:flex-row">
                                    <div className="grid w-full gap-2">
                                        <Label htmlFor="email">
                                            Email address
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            defaultValue={profile.email}
                                            required
                                            autoComplete="username"
                                            placeholder="Email address"
                                            className="mt-1 block w-full"
                                        />
                                        <InputError
                                            message={errors.email}
                                            className="mt-2"
                                        />
                                    </div>
                                    <div className="grid w-full gap-2">
                                        <Label htmlFor="phone">
                                            Phone Number
                                        </Label>
                                        <Input
                                            id="phone"
                                            type="tel"
                                            name="phone_number"
                                            defaultValue={
                                                profile.phone_number ?? ''
                                            }
                                            autoComplete="tel"
                                            placeholder="Phone number"
                                            className="mt-1 block w-full"
                                        />
                                        <InputError
                                            message={errors.phone_number}
                                            className="mt-2"
                                        />
                                    </div>
                                </div>
                                {mustVerifyEmail &&
                                    profile.email_verified_at === null && (
                                        <div>
                                            <p className="text-muted-foreground text-sm">
                                                Your email address is
                                                unverified.{' '}
                                                <Link
                                                    href={send()}
                                                    as="button"
                                                    type="button"
                                                    className="text-foreground underline underline-offset-4"
                                                >
                                                    Click here to re-send the
                                                    verification email.
                                                </Link>
                                            </p>
                                            {status ===
                                                'verification-link-sent' && (
                                                <div className="mt-2 text-sm font-medium text-green-600">
                                                    A new verification link has
                                                    been sent to your email
                                                    address.
                                                </div>
                                            )}
                                        </div>
                                    )}
                                {status &&
                                    status !== 'verification-link-sent' && (
                                        <p
                                            role="status"
                                            className="text-sm whitespace-pre-line"
                                        >
                                            {status}
                                        </p>
                                    )}
                                <Button
                                    disabled={processing}
                                    data-test="update-profile-button"
                                    className="mt-5"
                                >
                                    {processing && <Spinner />}Save Changes
                                </Button>
                            </>
                        )}
                    </Form>
                    <AccountDeactivation
                        hasLocalPassword={profile.has_local_password}
                    />
                </div>
            </div>
        </>
    );
}
Profile.layout = { breadcrumbs: [{ title: 'Profile settings', href: edit({ query: { nav_origin: 'account' } }) }] };
