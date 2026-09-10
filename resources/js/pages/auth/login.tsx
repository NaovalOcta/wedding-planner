import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { auth_register, auth_forgot_pass } from '@/routes';
import { store } from '@/routes/login';

type Props = {
  status?: string;
  canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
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
                  <InputError message={errors.email} />
                </div>

                <div className="grid gap-2">
                  <Label htmlFor="password">Password</Label>
                  <PasswordInput
                    id="password"
                    name="password"
                    required
                    tabIndex={2}
                    autoComplete="current-password"
                    placeholder="Password"
                  />
                  <InputError message={errors.password} />
                </div>

                <div className='grid grid-cols-2 gap-2'>
                  <div className="flex items-center space-x-3 cursor-pointer">
                    <Checkbox
                      id="remember"
                      name="remember"
                      tabIndex={3}
                    />
                    <Label className='cursor-pointer' htmlFor="remember">Remember me</Label>
                  </div>

                  <div className="flex items-center">
                    {canResetPassword && (
                      <TextLink
                        href={auth_forgot_pass()}
                        className="ml-auto text-sm"
                        tabIndex={5}
                      >
                        Forgot your password?
                      </TextLink>
                    )}
                  </div>
                </div>

                <Button
                  type="submit"
                  className="mt-4 w-full"
                  tabIndex={4}
                  disabled={processing}
                  data-test="login-button"
                >
                  {processing && <Spinner />}
                  Log in
                </Button>
              </div>
            </>
          )}
        </Form>
        <div className="mt-2 text-muted-foreground text-center text-sm">
          Don't have an account?{' '}
          <TextLink href={auth_register()} tabIndex={5}>
            Sign up
          </TextLink>
        </div>
      </div>

      {status && (
        <div className="mb-4 text-center text-sm font-medium text-green-600">
          {status}
        </div>
      )}
    </>
  );
}

Login.layout = {
  title: 'Log in to your account',
  description: 'Enter your email and password below to log in',
};
