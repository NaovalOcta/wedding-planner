import { Form, Head, usePage } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit as profile_edit } from '@/routes/settings/profile';
import type { Auth } from '@/types';
import { send } from '@/routes/verification';
import ProfilePhoto from '@/components/profile-photo';
import { useState, ChangeEvent } from 'react';
import PasswordInput from '@/components/password-input';
import { Separator } from '@radix-ui/react-separator';
import { Spinner } from '@/components/ui/spinner';
import { dummyUser } from '@/dummy_data/user';

type PageProps = {
  auth: Auth;
};

export default function Profile({
  mustVerifyEmail,
  status,
}: {
  mustVerifyEmail: boolean;
  status?: string;
}) {
  /**
   * TEST ONLY: UNCOMMENT WHEN BACKEND READY
   */
  // const { auth } = usePage<PageProps>().props;
  const auth = {
    user: dummyUser
  }

  // State to preview new profile picture
  const [previewUrl, setPreviewUrl] = useState<string | null>(null);
  // Function handler when the image file is selected
  const handleAvatarChange = (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (file) {
      const url = URL.createObjectURL(file);
      setPreviewUrl(url);
    }
  };

  return (
    <>
      <Head title="Profile settings" />
      <div>
        <div className="h-full space-y-6 bg-background p-0 md:p-6 break-all sm:break-normal truncate">
          <Form
            {...ProfileController.update.form()}
            options={{
              preserveScroll: true,
            }}
            className="h-full max-w-2xl mx-auto space-y-5 p-6 md:p-10 md:rounded-lg md:border border-border shadow-xs bg-white"
          >
            {({ processing, errors }) => (
              <>
                {/* Heading and Save/Submit Button */}
                <Heading
                  title="Profile Information"
                  description="Update your personal information"
                  variant="small"
                />
                {/* Profile Photo and Upload Section */}
                <div className="gap-5 flex flex-col sm:flex-row items-center">
                  {/* Profile Photo Section */}
                  <div className="relative">
                    <ProfilePhoto
                      id={auth.user.id}
                      avatar={previewUrl || auth.user.avatar}
                      name={auth.user.name}
                      size="lg"
                    />
                    <label
                      htmlFor="avatar"
                      className="absolute -bottom-1 -right-2 p-2 flex items-center bg-sidebar-accent rounded-full shadow-md border-2 border-slate-300 cursor-pointer hover:brightness-95 hover:text-white transition-colors"
                      title="Change Photo"
                    >
                      <Input
                        id="avatar"
                        name="avatar"
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={handleAvatarChange}
                      />
                      <i className="fa-solid fa-camera fa-md text-sidebar-accent-foreground"></i>
                    </label>
                  </div>
                  {/* User Name and Upload Photo Button Section */}
                  <div className="flex flex-col justify-center items-center sm:items-start">
                    <span className="text-sm font-semibold capitalize">{auth.user.name}</span>
                    <label
                      htmlFor="avatar"
                      className="cursor-pointer"
                      title="Change Photo"
                    >
                      <Input
                        id="avatar"
                        name="avatar"
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={handleAvatarChange}
                      />
                      <span className="text-xs font-semibold text-primary hover:brightness-115 cursor-pointer">Change Photo</span>
                    </label>
                  </div>
                </div>
                {/* Name Section */}
                <div className="mt-10 grid gap-2">
                  <Label htmlFor="name">Name</Label>
                  <Input
                    id="name"
                    className="mt-1 block w-full"
                    defaultValue={auth.user.name}
                    name="name"
                    required
                    autoComplete="name"
                    placeholder="Full name"
                  />
                  <InputError
                    className="mt-2"
                    message={errors.name}
                  />
                </div>
                {/* Email and Phone Number Section */}
                <div className="gap-5 flex flex-col xl:flex-row">
                  {/* Email Section */}
                  <div className="w-full grid gap-2">
                    <Label htmlFor="email">Email address</Label>
                    <Input
                      id="email"
                      type="email"
                      className="mt-1 block w-full"
                      defaultValue={auth.user.email}
                      name="email"
                      required
                      autoComplete="username"
                      placeholder="Email address"
                    />
                    <InputError
                      className="mt-2"
                      message={errors.email}
                    />
                  </div>
                  {/* Phone Number Section */}
                  <div className="w-full grid gap-2">
                    <Label htmlFor="phone">Phone Number</Label>
                    <Input
                      id="phone"
                      type="text"
                      className="mt-1 block w-full"
                      defaultValue={auth.user.phone_number}
                      name="phone_number"
                      required
                      autoComplete="phone_number"
                      placeholder="Phone number"
                    />
                    <InputError
                      className="mt-2"
                      message={errors.phone_number}
                    />
                  </div>
                </div>
                <Separator className="my-10" />
                {/* Change Password Section */}
                <div className="w-full gap-2 flex flex-col">
                  <Heading
                    title="Change Password"
                    description="Set a new passsword for your account"
                    variant="small"
                  />
                  <Separator className="my-1" />
                  {/* Password Input Section */}
                  <div className="space-y-5">
                    {/* Current Password Section */}
                    <div className="grid gap-2 w-full">
                      <Label htmlFor="password">Current Password</Label>
                      <PasswordInput
                        id="password"
                        autoComplete="current-password"
                        name="password"
                        placeholder="Current password"
                      />
                      <InputError message={errors.password} />
                    </div>
                    {/* New Password and Confirm Password Section */}
                    <div className="gap-5 flex flex-col xl:flex-row">
                      {/* New Password Section */}
                      <div className="w-full grid gap-2">
                        <Label htmlFor="new_password">
                          New Password
                        </Label>
                        <PasswordInput
                          id="new_password"
                          autoComplete="new-password"
                          name="new_password"
                          placeholder="New password"
                        />
                        <InputError
                          message={errors.new_password}
                        />
                      </div>
                      {/* Confirm Password Section */}
                      <div className="w-full grid gap-2">
                        <Label htmlFor="confirm_password">
                          Confirm Password
                        </Label>
                        <PasswordInput
                          id="confirm_password"
                          autoComplete="confirm-password"
                          name="confirm_password"
                          placeholder="Confirm password"
                        />
                        <InputError
                          message={errors.confirm_password}
                        />
                      </div>
                    </div>
                  </div>
                </div>
                {/* Email Verification Section */}
                {mustVerifyEmail &&
                  auth.user.email_verified_at === null && (
                    <div>
                      <p className="text-muted-foreground -mt-4 text-sm">
                        Your email address is unverified.{' '}
                        <Link
                          href={send()}
                          as="button"
                          className="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        >
                          Click here to re-send the
                          verification email.
                        </Link>
                      </p>
                      {status ===
                        'verification-link-sent' && (
                          <div className="mt-2 text-sm font-medium text-green-600">
                            A new verification link has been
                            sent to your email address.
                          </div>
                        )}
                    </div>
                  )
                }
                <Button
                  disabled={processing}
                  data-test="update-profile-button"
                  className="mt-5"
                >
                  {processing && <Spinner />}
                  Save Changes
                </Button>
              </>
            )}
          </Form>
        </div>
      </div>
    </>
  );
}

// Profile.layout = {
//   breadcrumbs: [
//     {
//       title: 'Profile settings',
//       href: profile_edit({ page: typeof window !== 'undefined' && window.location.href.includes("manage-project") ? 'manage-project' : 'dashboard' }),
//     },
//   ],
// };