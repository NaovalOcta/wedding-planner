import {
    accountRequestFailure,
    unknownAccountRequestOutcome,
} from '@/lib/account-request-failure';
import { renderToStaticMarkup } from 'react-dom/server';
import type { ReactNode } from 'react';
import { beforeEach, expect, test, vi } from 'vite-plus/test';
import AccountStatusMessage from '@/components/account-status-message';
import AccountDeactivation from '@/components/account-deactivation';
import DeleteUser from '@/components/delete-user';
import {
    GoogleLinkForm,
    GoogleUnlinkForm,
} from '@/components/settings/connected-accounts';
import Login from '@/pages/auth/login';
import MemberLogin from '@/pages/auth/member-login';
import Profile from '@/pages/settings/profile';
import Security from '@/pages/settings/security';
import ReactivateAccount from '@/pages/auth/reactivate-account';
import PermanentAccountDeletion from '@/pages/auth/permanent-account-deletion';
import * as ConfirmationPage from '@/pages/auth/confirm-password';
import type { SecuritySettingsProps } from '@/types/settings';

const state = vi.hoisted(() => ({
    props: {
        auth: { user: { account_status: 'active' } },
        errors: {},
        navigationContext: null as
            | import('@/types/navigation').NavigationContext
            | null,
    },
    post: vi.fn(),
    destroy: vi.fn(),
    failure: null as { message: string; unknownOutcome: boolean } | null,
    cooldownActive: false,
    formErrors: {} as Record<string, string>,
    forms: [] as Array<{
        action: string;
        onBefore?: () => boolean | void;
        onFinish?: () => void;
    }>,
}));

vi.mock('@/hooks/use-account-request-feedback', () => ({
    useAccountRequestFeedback: () => ({
        failure: state.failure,
        cooldownActive: state.cooldownActive,
        start: vi.fn(),
        finish: vi.fn(),
    }),
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: state.props }),
    router: { post: state.post, delete: state.destroy },
    Link: ({
        href,
        children,
        as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        as?: string;
    }) =>
        as === 'button' ? (
            <button {...props}>{children}</button>
        ) : (
            <a href={typeof href === 'string' ? href : href.url} {...props}>
                {children}
            </a>
        ),
    Form: ({
        children,
        action,
        method,
        className,
        onBefore,
        onFinish,
    }: {
        children: (props: {
            processing: boolean;
            errors: Record<string, string>;
            resetAndClearErrors: () => void;
        }) => ReactNode;
        action: string;
        method: 'get' | 'post';
        className?: string;
        onBefore?: () => boolean | void;
        onFinish?: () => void;
    }) => {
        state.forms.push({ action, onBefore, onFinish });
        return (
            <form action={action} method={method} className={className}>
                {children({
                    processing: false,
                    errors: state.formErrors,
                    resetAndClearErrors: vi.fn(),
                })}
            </form>
        );
    },
}));

vi.mock('@/components/ui/dialog', () => {
    const Container = ({ children }: { children: ReactNode }) => (
        <div>{children}</div>
    );
    return {
        Dialog: Container,
        DialogClose: Container,
        DialogContent: Container,
        DialogDescription: Container,
        DialogFooter: Container,
        DialogTitle: Container,
        DialogTrigger: Container,
    };
});

beforeEach(() => {
    state.props = {
        auth: { user: { account_status: 'active' } },
        errors: {},
        navigationContext: null,
    };
    state.forms = [];
    state.failure = null;
    state.cooldownActive = false;
    state.formErrors = {};
    vi.clearAllMocks();
});

test('password confirmation renders a current-password form instead of a blank page', () => {
    expect(ConfirmationPage).toHaveProperty('default');
    const html = renderToStaticMarkup(<ConfirmationPage.default />);
    expect(html).toContain('action="/user/confirm-password"');
    expect(html).toContain('method="post"');
    expect(html).toContain('name="password"');
    expect(html).toContain('autoComplete="current-password"');
    expect(html).toContain('Confirm password');
});

test('Profile displays escaped live data and keeps credential and deletion fields out of its save form', () => {
    const html = renderToStaticMarkup(
        <Profile
            mustVerifyEmail
            status={null}
            profile={{
                name: '<script>live name</script>',
                email: 'live@example.com',
                email_verified_at: null,
                phone_number: null,
                profile_photo_url: null,
                can_remove_profile_photo: false,
                has_local_password: true,
            }}
        />,
    );
    expect(html).toContain('&lt;script&gt;live name&lt;/script&gt;');
    expect(html).not.toContain('<script>');
    expect(html).toContain('live@example.com');
    expect(html).toContain('name="phone_number"');
    expect(html).toContain('id="profile-photo"');
    expect(html.match(/id="profile-photo"/g)).toHaveLength(1);
    expect(html).toContain('name="photo"');
    expect(html).not.toContain('Remove Photo');
    expect(html).toContain('Your email address is unverified.');
    const profileForm = html.match(
        /<form[^>]*action="\/settings\/profile[^>]*>[\s\S]*?<\/form>/,
    )?.[0];
    expect(profileForm).toBeDefined();
    expect(profileForm).not.toContain('name="password"');
    expect(profileForm).not.toContain('name="current_password"');
    expect(profileForm).not.toContain('confirm_permanent_deletion');
    expect(profileForm).not.toContain('name="photo"');
    expect(html).not.toContain('Delete account');
    expect(state.post).not.toHaveBeenCalled();
});

test('Profile mutation route retains the authorized Wedding ID as an exact string', () => {
    state.props.navigationContext = {
        state: 'ready',
        origin: 'wedding-dashboard',
        weddingId: '9007199254740993',
        dashboardTarget: null,
        checklistTarget: null,
        returnTarget: null,
        fallbackTarget: null,
    };

    renderToStaticMarkup(
        <Profile
            mustVerifyEmail={false}
            status={null}
            profile={{
                name: 'Profile Owner',
                email: 'owner@example.test',
                email_verified_at: null,
                phone_number: null,
                profile_photo_url: null,
                can_remove_profile_photo: false,
                has_local_password: true,
            }}
        />,
    );

    const profileForm = state.forms.find((form) =>
        form.action.startsWith('/settings/profile'),
    );
    expect(profileForm?.action).toContain('nav_origin=wedding-dashboard');
    expect(profileForm?.action).toContain('nav_wedding=9007199254740993');
});

test('Profile shows Remove Photo when a persisted reference remains without a display URL', () => {
    const html = renderToStaticMarkup(
        <Profile
            mustVerifyEmail={false}
            status={null}
            profile={{
                name: 'Profile Owner',
                email: 'owner@example.test',
                email_verified_at: null,
                phone_number: null,
                profile_photo_url: null,
                can_remove_profile_photo: true,
                has_local_password: true,
            }}
        />,
    );
    const removeButton = html.match(
        /<button[^>]*data-settings-action[^>]*>Remove Photo<\/button>/,
    )?.[0];

    expect(html).toMatch(/data-slot="avatar-fallback"[^>]*>PO<\/span>/);
    expect(removeButton).toBeDefined();
    expect(removeButton).not.toContain('disabled=""');
    expect(html).toContain('Remove profile photo?');
    expect(state.destroy).not.toHaveBeenCalled();
});

const googleProps: SecuritySettingsProps = {
    passwordRules: 'minlength: 8;',
    hasLocalPassword: false,
    canSetLocalPassword: true,
    firstLocalPasswordConfirmationReady: false,
    status: null,
    connectedAccounts: {
        google: {
            connected: false,
            email: null,
            canLink: false,
            canUnlink: false,
            unlinkBlockedReason: null,
        },
    },
};

test('Google-only Security requires confirmation and never asks for a current local password', () => {
    const html = renderToStaticMarkup(<Security {...googleProps} />);
    expect(html).toContain('Confirm Google identity');
    expect(html).toContain('/settings/password/google-confirmation');
    expect(html).not.toContain('name="current_password"');
    expect(html.match(/<input[^>]*name="password"[^>]*>/)?.[0]).toContain(
        ' disabled=""',
    );
    expect(
        html.match(/<button[^>]*data-test="update-password-button"[^>]*>/)?.[0],
    ).toContain(' disabled=""');
});

test('ready first-password confirmation enables only the separate creation form', () => {
    const html = renderToStaticMarkup(
        <Security {...googleProps} firstLocalPasswordConfirmationReady />,
    );
    expect(html.match(/<form[^>]*>/)?.[0]).toContain(
        'action="/settings/password"',
    );
    expect(html.match(/<form[^>]*>/)?.[0]).toContain('method="post"');
    expect(html).not.toContain('name="current_password"');
    expect(html.match(/<input[^>]*name="password"[^>]*>/)?.[0]).not.toContain(
        ' disabled=""',
    );
    expect(
        html.match(/<button[^>]*data-test="update-password-button"[^>]*>/)?.[0],
    ).not.toContain(' disabled=""');
    expect(state.post).not.toHaveBeenCalled();
});

test('local-password Security renders a dedicated change form and no first-password confirmation', () => {
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            hasLocalPassword
            canSetLocalPassword={false}
        />,
    );
    expect(html).toContain('name="current_password"');
    expect(html).toContain('_method=PUT');
    expect(html).not.toContain('Confirm Google identity');
});

test('active sensitive confirmation offers Profile continuation without automatic mutations', () => {
    const html = renderToStaticMarkup(
        <ReactivateAccount
            canReactivate={false}
            canPermanentlyDelete={false}
            requiresGoogleReauthentication
            status="Google reauthentication confirmed."
        />,
    );
    expect(html).toContain('Return to Profile');
    expect(html).toContain('href="/settings/profile"');
    expect(html).not.toContain('action="/account/reactivate"');
    expect(html).not.toContain('Permanent account deletion');
    expect(state.post).not.toHaveBeenCalled();
    expect(state.destroy).not.toHaveBeenCalled();
});

test('expired lifecycle entry exposes permanent deletion without submitting it', () => {
    state.props.auth.user.account_status = 'deactivated';
    const html = renderToStaticMarkup(
        <ReactivateAccount
            canReactivate={false}
            canPermanentlyDelete
            requiresGoogleReauthentication={false}
        />,
    );
    expect(html).toContain('href="/settings/account/permanent-deletion"');
    expect(html).not.toContain('type="submit"');
    expect(html).toContain('awaiting permanent deletion');
    expect(html).toContain('manual fallback');
    const deletion = renderToStaticMarkup(
        <PermanentAccountDeletion requiresGoogleReauthentication={false} />,
    );
    expect(deletion).toContain('Delete account');
    expect(state.destroy).not.toHaveBeenCalled();
});

test('deactivation explains automatic deletion and the impact on collaborative Weddings', () => {
    const html = renderToStaticMarkup(<AccountDeactivation hasLocalPassword />);
    expect(html).toContain('automatically');
    expect(html).toContain('Owned Weddings');
    expect(html).toContain('personal accounts');
    expect(html).toContain('30 days');
    expect(html).toContain('name="password"');
});

test('recoverable accounts show the server deadline and do not offer manual deletion', () => {
    state.props.auth.user.account_status = 'deactivated';
    const html = renderToStaticMarkup(
        <ReactivateAccount
            canReactivate
            canPermanentlyDelete={false}
            requiresGoogleReauthentication={false}
            reactivationDeadline="2026-11-10T00:00:00+00:00"
        />,
    );
    expect(html).toContain('dateTime="2026-11-10T00:00:00+00:00"');
    expect(html).toContain('UTC');
    expect(html).toContain('Reactivate');
    expect(html).not.toContain('href="/settings/account/permanent-deletion"');
});

test('account feedback preserves the exact title and paragraphs and escapes server text', () => {
    const message =
        'Akun berhasil dihapus\n\nFile foto sedang diproses.\n\n<script>unsafe</script>';
    const html = renderToStaticMarkup(
        <AccountStatusMessage message={message} />,
    );
    expect(html).toContain('Akun berhasil dihapus</p>');
    expect(html).toContain('File foto sedang diproses.</p>');
    expect(html).toContain('&lt;script&gt;unsafe&lt;/script&gt;</p>');
    expect(html.match(/<p/g)).toHaveLength(3);
    expect(html).not.toContain('<script>');
});

test('permanent deletion requires an accepted confirmation and the capability-specific credential', () => {
    const local = renderToStaticMarkup(
        <DeleteUser requiresGoogleReauthentication={false} />,
    );
    const checkbox = local.match(
        /<input[^>]*name="confirm_permanent_deletion"[^>]*>/,
    )?.[0];
    expect(checkbox).toContain('required=""');
    expect(checkbox).toContain('value="1"');
    expect(local).toContain('_method=DELETE');
    expect(local).toContain('name="password"');
    const google = renderToStaticMarkup(
        <DeleteUser requiresGoogleReauthentication />,
    );
    expect(google).not.toContain('name="password"');
    expect(google).toContain('/account/google-reauthenticate');
});

test('lifecycle forms refuse duplicate submissions until the request finishes', () => {
    renderToStaticMarkup(<AccountDeactivation hasLocalPassword />);
    renderToStaticMarkup(<DeleteUser requiresGoogleReauthentication={false} />);
    expect(state.forms).toHaveLength(2);
    for (const form of state.forms) {
        expect(form.onBefore).toBeDefined();
        expect(form.onBefore?.()).not.toBe(false);
        expect(form.onBefore?.()).toBe(false);
        form.onFinish?.();
        expect(form.onBefore?.()).not.toBe(false);
    }
});

test('Owner and Member login render the original multi-paragraph account status safely', () => {
    for (const Page of [Login, MemberLogin]) {
        const html = renderToStaticMarkup(
            <Page
                canResetPassword
                status={
                    'Password akun telah berubah\n\n<script>server text</script>'
                }
            />,
        );
        expect(html).toContain('Password akun telah berubah</p>');
        expect(html).toContain('&lt;script&gt;server text&lt;/script&gt;</p>');
        expect(html).not.toContain('<script>');
        expect(html).toContain('name="email"');
        expect(html).toContain('name="password"');
    }
});

test('retryable lock feedback preserves the server message while unknown writes require a fresh read', () => {
    const message = 'Permintaan belum dapat diproses. Silakan coba kembali.';
    expect(accountRequestFailure({ status: 503, data: message })).toEqual({
        message,
        unknownOutcome: false,
    });
    const unknown = accountRequestFailure({
        status: 500,
        data: '<html>private exception details</html>',
    });
    expect(unknown?.unknownOutcome).toBe(true);
    expect(unknown?.message).not.toContain('private exception details');
    expect(unknown?.message).not.toContain('berhasil');
    expect(unknownAccountRequestOutcome().unknownOutcome).toBe(true);
    expect(
        accountRequestFailure({ status: 403, data: 'Forbidden' }),
    ).toBeNull();
});

test('permanent deletion preserves account refusal paragraphs and escapes markup without changing field errors', () => {
    state.props.errors = {
        account:
            'Deletion refused\n\nPhoto inspection failed\nTry later <script>unsafe</script>',
    };
    const html = renderToStaticMarkup(
        <DeleteUser requiresGoogleReauthentication={false} />,
    );
    expect(html).toContain('whitespace-pre-line');
    expect(html).toContain('Deletion refused</p>');
    expect(html).toContain(
        'Photo inspection failed\nTry later &lt;script&gt;unsafe&lt;/script&gt;</p>',
    );
    expect(html).not.toContain('<script>');
    state.props.errors = { account: 'Deletion refused' };
    state.formErrors = {
        password: 'The password is incorrect.',
        confirm_permanent_deletion: 'Explicit confirmation is required.',
    };
    expect(
        renderToStaticMarkup(
            <DeleteUser requiresGoogleReauthentication={false} />,
        ),
    ).toContain('Deletion refused</p>');
    const validation = renderToStaticMarkup(
        <DeleteUser requiresGoogleReauthentication={false} />,
    );
    expect(validation).toContain('The password is incorrect.</p>');
    expect(validation).toContain('Explicit confirmation is required.</p>');
});

test('Security disables only its password mutation during a server cooldown and explains when to retry', () => {
    state.cooldownActive = true;
    state.failure = {
        message: 'Permintaan belum dapat diproses. Silakan coba kembali.',
        unknownOutcome: false,
    };
    const html = renderToStaticMarkup(
        <Security
            passwordRules="minlength: 8"
            hasLocalPassword
            canSetLocalPassword={false}
            firstLocalPasswordConfirmationReady={false}
            status={null}
            connectedAccounts={{
                google: {
                    connected: true,
                    email: 'linked@example.com',
                    canLink: false,
                    canUnlink: true,
                    unlinkBlockedReason: null,
                },
            }}
        />,
    );
    expect(
        html.match(/<button[^>]*data-test="update-password-button"[^>]*>/)?.[0],
    ).toContain('disabled=""');
    expect(html).toContain('Tunggu hingga jeda server selesai');
    expect(state.forms[0].onBefore).toBeDefined();
});

test.each([false, true])(
    'Security keeps the password form and feedback in the Profile card (local password: %s)',
    (hasLocalPassword) => {
        state.formErrors = { password: 'Password validation feedback' };
        const html = renderToStaticMarkup(
            <Security
                {...googleProps}
                hasLocalPassword={hasLocalPassword}
                status="Security status feedback"
            />,
        );
        const profile = renderToStaticMarkup(
            <Profile
                mustVerifyEmail={false}
                status={null}
                profile={{
                    name: 'Test',
                    email: 'test@example.com',
                    email_verified_at: null,
                    phone_number: null,
                    profile_photo_url: null,
                    can_remove_profile_photo: false,
                    has_local_password: true,
                }}
            />,
        );
        const shell = 'bg-background h-full space-y-6 p-0 md:p-6';
        const card =
            'md:border-border mx-auto max-w-2xl space-y-5 bg-white p-6 shadow-xs md:rounded-lg md:border md:p-10';
        expect(profile).toContain(`class="${shell}"`);
        expect(profile).toContain(`class="${card}"`);
        expect(html).toContain(`<div class="${shell}"><div class="${card}">`);
        expect(html).toMatch(
            /Security status feedback[\s\S]*<form[\s\S]*Password validation feedback[\s\S]*Save<\/button><\/div><\/form>[\s\S]*Connected accounts[\s\S]*<\/div><\/div>$/,
        );
        expect(html.match(/<form/g)).toHaveLength(1);
        expect(html).toContain('for="password"');
        expect(html).toContain('Show password');
    },
);

const connectedAccounts = (
    google: Partial<SecuritySettingsProps['connectedAccounts']['google']> = {},
) => ({
    google: {
        connected: false,
        email: null,
        canLink: true,
        canUnlink: false,
        unlinkBlockedReason: null,
        ...google,
    },
});

test('Security renders Connected Accounts immediately below the password section', () => {
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            hasLocalPassword
            canSetLocalPassword={false}
            connectedAccounts={connectedAccounts()}
        />,
    );
    expect(html).toContain('Connected accounts');
    expect(html).toContain('Google');
    expect(html).toContain('Not connected');
    expect(html.indexOf('Connected accounts')).toBeGreaterThan(
        html.lastIndexOf('</form>'),
    );
});

test('Security shows a callback Google Link failure outside the closed Link dialog', () => {
    state.props.errors = {
        google_link: 'Google account cannot be connected. Use another account.',
    };
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            hasLocalPassword
            canSetLocalPassword={false}
            connectedAccounts={connectedAccounts()}
        />,
    );
    expect(html).toContain(
        'Google account cannot be connected. Use another account.',
    );
});

test('Security presents the connected Google email and the Unlink action', () => {
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            hasLocalPassword
            canSetLocalPassword={false}
            connectedAccounts={connectedAccounts({
                connected: true,
                email: 'linked.google@example.com',
                canLink: false,
                canUnlink: true,
            })}
        />,
    );
    expect(html).toContain('linked.google@example.com');
    expect(html).toContain('Connected');
    expect(html).toContain('Unlink');
    expect(html).not.toContain('Not connected');
});

test('Security shows an honest unavailable state for legacy null Google email', () => {
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            hasLocalPassword
            canSetLocalPassword={false}
            connectedAccounts={connectedAccounts({
                connected: true,
                email: null,
                canLink: false,
                canUnlink: true,
            })}
        />,
    );
    expect(html).toContain('Google email unavailable');
    expect(html).not.toContain('Not connected');
});

test('Security disables Unlink for Google-only accounts and points to the password section', () => {
    const html = renderToStaticMarkup(
        <Security
            {...googleProps}
            connectedAccounts={connectedAccounts({
                connected: true,
                email: 'google.only@example.com',
                canLink: false,
                canUnlink: false,
                unlinkBlockedReason: 'local_password_required',
            })}
        />,
    );
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Unlink<\/button>/);
    expect(html).toContain('Set a local password above');
});

test('Link dialog form posts only the current password to the typed route', () => {
    const html = renderToStaticMarkup(
        <GoogleLinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );
    const form = state.forms.at(-1);
    expect(form?.action).toBe(
        '/settings/security/google/link?nav_origin=account',
    );
    expect(html).toContain('name="current_password"');
    expect(html).toContain('autoComplete="current-password"');
    expect(html).toContain('Continue to Google');
    expect(html).not.toContain('name="email"');
    expect(html).not.toContain('name="provider"');
});

test('Google forms preserve the authorized Wedding navigation query', () => {
    state.props.navigationContext = {
        state: 'ready',
        origin: 'wedding-dashboard',
        weddingId: '42',
        dashboardTarget: null,
        checklistTarget: null,
        returnTarget: null,
        fallbackTarget: null,
    };

    renderToStaticMarkup(
        <GoogleLinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );
    renderToStaticMarkup(
        <GoogleUnlinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );

    const [linkForm, unlinkForm] = state.forms.slice(-2);
    expect(linkForm?.action).toBe(
        '/settings/security/google/link?nav_origin=wedding-dashboard&nav_wedding=42',
    );
    expect(unlinkForm?.action).toBe(
        '/settings/security/google/unlink?nav_origin=wedding-dashboard&nav_wedding=42',
    );
});

test('Unlink dialog form posts only the current password to the typed route', () => {
    const html = renderToStaticMarkup(
        <GoogleUnlinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );
    const form = state.forms.at(-1);
    expect(form?.action).toBe(
        '/settings/security/google/unlink?nav_origin=account',
    );
    expect(html).toContain('name="current_password"');
    expect(html).toContain('Unlink');
});

test('Google forms surface scoped password and operation errors plus cooldown feedback', () => {
    state.formErrors = {
        current_password: 'The password is incorrect.',
        google_link: 'Google account cannot be connected.',
    };
    state.failure = {
        message: 'Permintaan belum dapat diproses. Silakan coba kembali.',
        unknownOutcome: false,
    };
    state.cooldownActive = true;
    const html = renderToStaticMarkup(
        <GoogleLinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );
    expect(html).toContain('The password is incorrect.');
    expect(html).toContain('Google account cannot be connected.');
    expect(html).toContain('Permintaan belum dapat diproses.');
    expect(html).toContain('Wait until the server cooldown ends');
});

test('an unknown outcome disables resubmission and asks for a fresh read', () => {
    state.failure = {
        message: 'Status permintaan belum dapat dipastikan',
        unknownOutcome: true,
    };
    const html = renderToStaticMarkup(
        <GoogleUnlinkForm onCancel={vi.fn()} onSuccess={vi.fn()} />,
    );
    expect(html).toContain('Reload Security settings');
    expect(html).toMatch(
        /<button[^>]*type="submit"[^>]*disabled=""[^>]*>[\s\S]*?Unlink<\/button>/,
    );
});
