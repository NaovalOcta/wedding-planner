import { renderToStaticMarkup } from 'react-dom/server';
import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import AppearanceTabs from '@/components/appearance-tabs';
import { initializeTheme, useAppearance } from '@/hooks/use-appearance';

let classes: Set<string>;
let style: { colorScheme: string };
let storage: Map<string, string>;
let browserDocument: { cookie: string; documentElement: object };

beforeEach(() => {
    classes = new Set(['dark', 'existing-class']);
    style = { colorScheme: 'dark' };
    storage = new Map();
    browserDocument = {
        cookie: '',
        documentElement: {
            classList: {
                remove: (name: string) => classes.delete(name),
                toggle: (name: string, enabled: boolean) =>
                    enabled ? classes.add(name) : classes.delete(name),
            },
            style,
        },
    };
    const localStorage = {
        getItem: (key: string) => storage.get(key) ?? null,
        setItem: (key: string, value: string) => storage.set(key, value),
    };
    vi.stubGlobal('document', browserDocument);
    vi.stubGlobal('localStorage', localStorage);
    vi.stubGlobal('window', {
        localStorage,
        matchMedia: () => {
            throw new Error('System theme detection is disabled');
        },
    });
});

afterEach(() => vi.unstubAllGlobals());

test.each(['dark', 'system', 'light', null])(
    'initialization enforces light mode with stored preference %s',
    (stored) => {
        if (stored !== null) {
            storage.set('appearance', stored);
        }
        browserDocument.cookie = `appearance=${stored ?? 'system'}`;

        initializeTheme();

        expect(classes.has('dark')).toBe(false);
        expect(classes.has('existing-class')).toBe(true);
        expect(style.colorScheme).toBe('light');
        expect(storage.get('appearance')).toBe('light');
        expect(browserDocument.cookie).toContain('appearance=light;');
    },
);

test('light mode still applies when browser storage is unavailable', () => {
    const blockedStorage = {
        getItem: () => {
            throw new Error('Storage unavailable');
        },
        setItem: () => {
            throw new Error('Storage unavailable');
        },
    };
    vi.stubGlobal('localStorage', blockedStorage);
    vi.stubGlobal('window', { localStorage: blockedStorage });

    expect(() => initializeTheme()).not.toThrow();
    expect(classes.has('dark')).toBe(false);
    expect(style.colorScheme).toBe('light');
});

test('appearance renders as light during server rendering', () => {
    vi.unstubAllGlobals();
    function AppearanceProbe() {
        const { appearance, resolvedAppearance } = useAppearance();
        return <output>{`${appearance}/${resolvedAppearance}`}</output>;
    }

    expect(() => initializeTheme()).not.toThrow();
    expect(renderToStaticMarkup(<AppearanceProbe />)).toBe(
        '<output>light/light</output>',
    );
});

test('appearance settings display light mode without unsupported theme controls', () => {
    const html = renderToStaticMarkup(<AppearanceTabs />);

    expect(html).toContain('Light');
    expect(html).not.toContain('Dark');
    expect(html).not.toContain('System');
    expect(html).not.toContain('<button');
});
