import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';
import TextLink from '@/components/text-link';
import { login } from '@/routes';
import { member, owner } from '@/routes/login';

type Props = {
  token: string;
  email: string;
  passwordRules: string;
  authenticationEntry: 'owner' | 'member' | null;
};

export default function ResetPassword({ token, email, passwordRules, authenticationEntry }: Props) {
  const loginRoute = authenticationEntry === 'member' ? member() : authenticationEntry === 'owner' ? owner() : login();
  return (
    <>
      <Head title="Reset password" />

      <div>
        <Form
          {...update.form()}
          transform={(data) => ({ ...data, token, email })}
          resetOnSuccess={['password', 'password_confirmation']}
        >
          {({ processing, errors }) => (
            <div className="grid gap-4">
              <div className="grid gap-2">
                <Label htmlFor="email">Email</Label>
                <Input
                  id="email"
                  type="email"
                  name="email"
                  autoComplete="email"
                  value={email}
                  className="w-full mt-1 block text-muted-foreground"
                  readOnly
                />
                <InputError
                  message={errors.email}
                />
              </div>

              <div className="grid gap-2">
                <Label htmlFor="password">Password</Label>
                <PasswordInput
                  id="password"
                  name="password"
                  autoComplete="new-password"
                  className="mt-1 block w-full"
                  autoFocus
                  placeholder="Password"
                  passwordrules={passwordRules}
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
                  autoComplete="new-password"
                  className="mt-1 block w-full"
                  placeholder="Confirm password"
                  passwordrules={passwordRules}
                />
                <InputError
                  message={errors.password_confirmation}
                  className="mt-2"
                />
              </div>

              <Button
                type="submit"
                className="mt-4 w-full"
                disabled={processing}
                data-test="reset-password-button"
              >
                {processing && <Spinner />}
                Reset password
              </Button>
            </div>
          )}
        </Form>
        <div className="mt-2 text-muted-foreground text-center text-sm">
          Back to Login?{' '}
          <TextLink href={loginRoute} tabIndex={5}>
            Sign in
          </TextLink>
        </div>
      </div>
    </>
  );
}

ResetPassword.layout = {
  title: 'Reset password',
  description: 'Please enter your new password below',
};
