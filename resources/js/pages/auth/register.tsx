import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { auth_login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
  passwordRules: string;
};

export default function Register({ passwordRules }: Props) {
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
                  <Label htmlFor="phone_num">Phone number</Label>
                  <Input
                    id="phone_num"
                    type="text"
                    name="phone_num"
                    required
                    tabIndex={3}
                    placeholder="08123456789"
                  />
                  <InputError message={errors.phone_num} />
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
        <div className="mt-2 text-muted-foreground text-center text-sm">
          Already have an account?{' '}
          <TextLink href={auth_login()} tabIndex={6}>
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
