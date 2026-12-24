// Components
import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { member, owner } from '@/routes/login';
import { email } from '@/routes/password';

export default function ForgotPassword({ status, authenticationEntry }: { status?: string; authenticationEntry: 'owner' | 'member' | null }) {
  const loginRoute = authenticationEntry === 'member' ? member() : authenticationEntry === 'owner' ? owner() : login();
  return (
    <>
      <Head title="Forgot password" />

      {status && (
        <div className="mb-4 text-center text-sm font-medium text-green-600">
          {status}
        </div>
      )}

      <div>
        <Form {...email.form()}>
          {({ processing, errors }) => (
            <>
              <div className="grid gap-4">
                <div className="grid gap-2">
                  <Label htmlFor="email">Email address</Label>
                  <Input
                    id="email"
                    type="email"
                    name="email"
                    autoComplete="off"
                    autoFocus
                    placeholder="email@example.com"
                  />

                  <InputError message={errors.email} />
                </div>

                <Button
                  type="submit"
                  className="w-full mt-4"
                  disabled={processing}
                  data-test="email-password-reset-link-button"
                >
                  {processing && <Spinner />}
                  Validate Email
                </Button>
              </div>
            </>
          )}
        </Form>
        <div className="mt-2 text-muted-foreground space-x-1 text-center text-sm">
          <span>Remember your password?</span>
          <TextLink href={loginRoute}>Sign In</TextLink>
        </div>
      </div>
    </>
  );
}

ForgotPassword.layout = {
  title: 'Forgot password',
  description: 'Enter your email to receive a password reset link',
};
