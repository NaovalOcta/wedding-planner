// Components
import { Form, Head, Link } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { reset_pass as auth_reset_pass, login as auth_login } from '@/routes/auth';
import { email } from '@/routes/password';
import { ButtonLink } from '@/components/debug_ui/button-link';

export default function ForgotPassword({ status }: { status?: string }) {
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

                <ButtonLink href={auth_reset_pass()} className="w-full mt-4">Validate Email</ButtonLink>
                {/* <Button
                  className="w-full"
                  disabled={processing}
                  data-test="email-password-reset-link-button"
                >
                  {processing && (
                    <LoaderCircle className="h-4 w-4 animate-spin" />
                  )}
                  Email password reset link
                </Button> */}
              </div>
            </>
          )}
        </Form>
        <div className="mt-2 text-muted-foreground space-x-1 text-center text-sm">
          <span>Remember your password?</span>
          <TextLink href={auth_login()}>Sign In</TextLink>
        </div>
      </div>
    </>
  );
}

ForgotPassword.layout = {
  title: 'Forgot password',
  description: 'Enter your email to receive a password reset link',
};
