import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login as auth_login } from '@/routes/auth';
import { invited_projects as member_invited_projects } from '@/routes/member';
import { store } from '@/routes/login';

type Props = {
  status?: string;
  canResetPassword: boolean;
};

export default function MemberLogin({ status, canResetPassword }: Props) {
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
                  <Label htmlFor="invitation_code">Invitation Code</Label>
                  <Input
                    id="invitation_code"
                    type="text"
                    name="invitation_code"
                    required
                    tabIndex={2}
                    autoComplete="invitation_code"
                    placeholder="INV-W3D-412"
                  />
                  <InputError message={errors.email} />
                </div>

                <div className="flex items-center space-x-3 cursor-pointer">
                  <Checkbox
                    id="remember"
                    name="remember"
                    tabIndex={3}
                  />
                  <Label className='cursor-pointer' htmlFor="remember">Remember me</Label>
                </div>

                {/* UNCOMMENT IF BACKEND READY */}
                {/* <Button
                  type="submit"
                  className="mt-4 w-full"
                  tabIndex={4}
                  disabled={processing}
                  data-test="login-button"
                >
                  {processing && <Spinner />}
                  Sign In as Member
                </Button>

                {/* TEST ONLY: TESTING FRONTEND ROUTE */}
                <Button
                  type="button"
                  className="mt-4 w-full"
                  asChild
                >
                  <Link href={member_invited_projects()}>
                    Sign In as Member
                  </Link>
                </Button>
              </div>
            </>
          )}
        </Form>
        <div className="mt-3 max-w-70 mx-auto text-muted-foreground text-center text-sm">
          Want to create your own wedding plan?{' '}
          <TextLink href={auth_login()} tabIndex={6}>
            Sign in as Couple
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

MemberLogin.layout = {
  title: 'Sign In as Member',
  description: 'Enter your email and Invitation Code below to sign in',
};
