import { Form, Head } from '@inertiajs/react';
import { redirect } from '@/routes/auth/google';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { member, owner } from '@/routes/login';
import { store } from '@/routes/register';

type Props = {
  passwordRules: string;
  authenticationEntry: 'owner' | 'member' | null;
};

export default function Register({ passwordRules, authenticationEntry }: Props) {
  const loginRoute = authenticationEntry === 'member' ? member() : authenticationEntry === 'owner' ? owner() : login();
  return (
    <>
      <Head title="Register" />
      <div>
        <Form
          {...store.form()}
          resetOnSuccess={['password', 'password_confirmation']}
          disableWhileProcessing
          className="flex flex-col gap-6"
        >
          {({ processing, errors }) => (
            <>
              <div className="grid gap-4">
                <div className="grid gap-2">
                  <Label htmlFor="name">Name</Label>
                  <Input
                    id="name"
                    type="text"
                    required
                    autoFocus
                    tabIndex={1}
                    autoComplete="name"
                    name="name"
                    placeholder="Full name"
                  />
                  <InputError
                    message={errors.name}
                    className="mt-2"
                  />
                </div>

                <div className="grid gap-2">
                  <Label htmlFor="email">Email address</Label>
                  <Input
                    id="email"
                    type="email"
                    required
                    tabIndex={2}
                    autoComplete="email"
                    name="email"
                    placeholder="email@example.com"
                  />
                  <InputError message={errors.email} />
                </div>

                <div className="grid gap-2">
                  <Label htmlFor="phone_number">Phone number</Label>
                  <Input
                    id="phone_number"
                    type="text"
                    name="phone_number"
                    required
                    tabIndex={3}
                    placeholder="08123456789"
                  />
                  <InputError message={errors.phone_number} />
                </div>

                <div className="w-full gap-2 flex flex-row">
                  <div className="grid gap-2 w-full">
                    <Label htmlFor="password">Password</Label>
                    <PasswordInput
                      id="password"
                      required
                      tabIndex={4}
                      autoComplete="new-password"
                      name="password"
                      placeholder="Password"
                      passwordrules={passwordRules}
                    />
                    <InputError message={errors.password} />
                  </div>

                  <div className="w-full grid gap-2">
                    <Label htmlFor="password_confirmation">
                      Confirm password
                    </Label>
                    <PasswordInput
                      id="password_confirmation"
                      required
                      tabIndex={5}
                      autoComplete="new-password"
                      name="password_confirmation"
                      placeholder="Confirm password"
                      passwordrules={passwordRules}
                    />
                    <InputError
                      message={errors.password_confirmation}
                    />
                  </div>
                </div>

                <Button
                  type="submit"
                  className="mt-4 w-full"
                  tabIndex={6}
                  data-test="register-user-button"
                >
                  {processing && <Spinner />}
                  Create account
                </Button>
              </div>
            </>
          )}
        </Form>
        <div className="my-2 flex flex-row items-center gap-2">
          <div className="w-full border border-border rounded-full" />
          <span className="text-muted-foreground text-sm">Or</span>
          <div className="w-full border border-border rounded-full" />
        </div>
        <Button variant="outline" className="flex flex-row items-center gap-2 w-full bg-white hover:bg-slate-100 text-black hover:text-black" tabIndex={5} asChild>
          <a href={redirect.url()}>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
              <path
                d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.05z"
                fill="#4285F4"
              />
              <path
                d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                fill="#34A853"
              />
              <path
                d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"
                fill="#FBBC05"
              />
              <path
                d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"
                fill="#EA4335"
              />
            </svg>
            <span className="font-bold">Sign Up with Google</span>
          </a>
        </Button>
        <div className="mt-3 text-muted-foreground text-center text-sm">
          Already have an account?{' '}
          <TextLink href={loginRoute} tabIndex={6}>
            Log in
          </TextLink>
        </div>
      </div>
    </>
  );
}

Register.layout = {
  title: 'Create an account',
  description: 'Enter your details below to create your account',
};
