import AccountStatusMessage from '@/components/account-status-message';
import { Form, Head, usePage } from '@inertiajs/react';
import { redirect } from '@/routes/auth/google';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { owner as auth_login } from '@/routes/login';
import { store } from '@/routes/login';
import { request as forgotPassword } from '@/routes/password';
import PasswordInput from '@/components/password-input';

type Props = {
  status?: string;
  canResetPassword: boolean;
};

export default function MemberLogin({ status, canResetPassword }: Props) {
  const serverErrors = usePage().props.errors;
  return (
    <>
      <Head title="Log in" />
      <div>
        <Form
          {...store.form()}
          resetOnSuccess={['password']}
          className="flex flex-col gap-6"
        >
          {({ processing, errors }) => (
            <>
              <div className="grid gap-4">
                <div className="grid gap-2">
                  <Label htmlFor="email">Email address</Label>
                  <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autoFocus
                    tabIndex={1}
                    autoComplete="email"
                    placeholder="email@example.com"
                  />
                  <InputError message={errors.email ?? serverErrors.email} />
                </div>

                <div className="grid gap-2 w-full">
                  <Label htmlFor="password">Password</Label>
                  <PasswordInput
                    id="password"
                    required
                    tabIndex={2}
                    autoComplete="current-password"
                    name="password"
                    placeholder="Password"
                  />
                  <InputError message={errors.password} />
                </div>

                <div className="flex items-center space-x-3 cursor-pointer">
                  <Checkbox
                    id="remember"
                    name="remember"
                    tabIndex={3}
                  />
                  <Label className='cursor-pointer' htmlFor="remember">Remember me</Label>
                  {canResetPassword && (
                    <TextLink href={forgotPassword()} className="ml-auto text-sm" tabIndex={5}>
                      Forgot your password?
                    </TextLink>
                  )}
                </div>

                <Button
                  type="submit"
                  className="mt-4 w-full"
                  tabIndex={4}
                  disabled={processing}
                  data-test="login-button"
                >
                  {processing && <Spinner />}
                  Sign In as Member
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

        <Button variant="outline" className="flex flex-row items-center gap-2 w-full bg-white hover:bg-slate-100 hover:text-black" tabIndex={6} asChild>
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
            <span className="font-bold">Sign In with Google</span>
          </a>
        </Button>
        <div className="mt-3 text-muted-foreground text-center text-sm">
          Don't have an account?{' '}
          <TextLink href={register()} tabIndex={7}>
            Sign up
          </TextLink>
        </div>
        <div className="mt-3 max-w-70 mx-auto text-muted-foreground text-center text-sm">
          Want to create your own wedding plan?{' '}
          <TextLink href={auth_login()} tabIndex={8}>
            Sign in as Couple
          </TextLink>
        </div>
      </div>

      {status && (
        <AccountStatusMessage message={status} className="mb-4 text-center text-sm font-medium text-green-600" />
      )}
    </>
  );
}

MemberLogin.layout = {
  title: 'Sign In as Member',
  description: 'Enter your email and password below to sign in',
};
