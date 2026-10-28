export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type NavigationEntry = 'owner' | 'member' | null;

export type Auth = {
    navigationEntry: NavigationEntry;
    user: User | null;
};
