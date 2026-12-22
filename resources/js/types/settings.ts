export type ProfileSettingsProps = {
    profile: {
        name: string;
        email: string;
        email_verified_at: string | null;
        phone_number: string | null;
        profile_photo_url: string | null;
        can_remove_profile_photo: boolean;
        has_local_password: boolean;
    };
    mustVerifyEmail: boolean;
    status?: string | null;
};

export type GoogleConnectedAccount = {
    connected: boolean;
    email: string | null;
    canLink: boolean;
    canUnlink: boolean;
    unlinkBlockedReason: 'local_password_required' | null;
};

export type ConnectedAccounts = {
    google: GoogleConnectedAccount;
};

export type SecuritySettingsProps = {
    passwordRules: string;
    hasLocalPassword: boolean;
    canSetLocalPassword: boolean;
    firstLocalPasswordConfirmationReady: boolean;
    status?: string | null;
    connectedAccounts: ConnectedAccounts;
};
