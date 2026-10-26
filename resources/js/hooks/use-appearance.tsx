export type ResolvedAppearance = 'light';
export type Appearance = ResolvedAppearance;

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
};

export function initializeTheme(): void {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.remove('dark');
    document.documentElement.style.colorScheme = 'light';

    try {
        document.cookie =
            'appearance=light;path=/;max-age=31536000;SameSite=Lax';
        window.localStorage.setItem('appearance', 'light');
    } catch {
        // Light mode does not depend on browser persistence being available.
    }
}

export function useAppearance(): UseAppearanceReturn {
    return {
        appearance: 'light',
        resolvedAppearance: 'light',
        updateAppearance: initializeTheme,
    } as const;
}
