import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import { accountRequestFailure } from '@/lib/account-request-failure';
import { useAccountRequestFeedback } from '@/hooks/use-account-request-feedback';

// The installed runner has no DOM renderer. Run hook callbacks with persistent
// hook slots; browser mounting and Inertia's XHR transport remain separate checks.
const harness = vi.hoisted(() => ({
    slots: [] as unknown[],
    cursor: 0,
    effects: [] as Array<() => void | (() => void)>,
    cleanups: [] as Array<() => void>,
    listeners: new Map<string, (event: unknown) => void>(),
}));

vi.mock('react', () => ({
    useRef: (initial: unknown) => {
        const index = harness.cursor++;
        harness.slots[index] ??= { current: initial };
        return harness.slots[index];
    },
    useState: (initial: unknown) => {
        const index = harness.cursor++;
        if (!(index in harness.slots)) harness.slots[index] = initial;
        return [
            harness.slots[index],
            (value: unknown) => {
                harness.slots[index] = value;
            },
        ];
    },
    useEffect: (effect: () => void | (() => void)) => {
        const index = harness.cursor++;
        if (!(index in harness.slots)) {
            harness.slots[index] = true;
            harness.effects.push(effect);
        }
    },
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        on: (name: string, callback: (event: unknown) => void) => {
            harness.listeners.set(name, callback);
            return () => {
                harness.listeners.delete(name);
            };
        },
    },
}));

function renderHook() {
    harness.cursor = 0;
    const result = useAccountRequestFeedback();
    for (const effect of harness.effects.splice(0)) {
        const cleanup = effect();
        if (cleanup) harness.cleanups.push(cleanup);
    }
    return result;
}

function httpFailure(headers?: Record<string, string>, status = 503) {
    const preventDefault = vi.fn();
    harness.listeners.get('httpException')?.({
        detail: {
            response: {
                status,
                data: 'Permintaan belum dapat diproses. Silakan coba kembali.',
                headers,
            },
        },
        preventDefault,
    });
    return preventDefault;
}

beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-10-11T00:00:00Z'));
    harness.slots = [];
    harness.effects = [];
    harness.cleanups = [];
    harness.listeners.clear();
});

afterEach(() => {
    for (const cleanup of harness.cleanups) cleanup();
    vi.useRealTimers();
});

test.each([
    ['seconds', '10', 10000],
    ['HTTP date', 'Sun, 11 Oct 2026 00:00:10 GMT', 10000],
])(
    'known retryable response interprets Retry-After %s',
    (_, header, expected) => {
        expect(
            accountRequestFailure({
                status: 503,
                data: 'Permintaan belum dapat diproses. Silakan coba kembali.',
                headers: { 'Retry-After': header },
            })?.retryAfterMilliseconds,
        ).toBe(expected);
    },
);

test.each([
    undefined,
    '',
    '-1',
    '1.5',
    'garbage',
    '999999999999999999',
    'Thu, 31 Feb 2026 00:00:00 GMT',
])('invalid or missing Retry-After %s adds no blocking duration', (header) => {
    const hook = renderHook();
    hook.start();
    httpFailure(header === undefined ? undefined : { 'retry-after': header });
    hook.finish();
    expect(renderHook().cooldownActive).toBe(false);
    expect(renderHook().start()).not.toBe(false);
    expect(vi.getTimerCount()).toBe(0);
});

test('known retryable cooldown blocks duplicate and premature submissions then releases at expiry', () => {
    const hook = renderHook();
    expect(hook.start()).not.toBe(false);
    expect(hook.start()).toBe(false);
    expect(httpFailure({ 'retry-after': '10' })).toHaveBeenCalledOnce();
    hook.finish();
    expect(renderHook().cooldownActive).toBe(true);
    expect(hook.start()).toBe(false);
    vi.advanceTimersByTime(9999);
    expect(renderHook().start()).toBe(false);
    vi.advanceTimersByTime(1);
    expect(renderHook().cooldownActive).toBe(false);
    expect(renderHook().start()).not.toBe(false);
    expect(renderHook().failure).toBeNull();
});

test('unmount cancels cooldown resources and removes transport subscriptions', () => {
    const hook = renderHook();
    hook.start();
    httpFailure({ 'retry-after': '10' });
    hook.finish();
    expect(vi.getTimerCount()).toBe(1);
    for (const cleanup of harness.cleanups) cleanup();
    harness.cleanups = [];
    expect(vi.getTimerCount()).toBe(0);
    expect(harness.listeners.size).toBe(0);
});

test('unknown outcomes stay blocked after time passes and unrelated responses are ignored', () => {
    const hook = renderHook();
    expect(httpFailure({ 'retry-after': '10' })).not.toHaveBeenCalled();
    hook.start();
    httpFailure({ 'retry-after': '10' }, 500);
    hook.finish();
    vi.advanceTimersByTime(60000);
    expect(renderHook().failure?.unknownOutcome).toBe(true);
    expect(renderHook().start()).toBe(false);
    expect(vi.getTimerCount()).toBe(0);
});

test('network failures preserve the unknown-outcome safeguard without adding a cooldown', () => {
    const hook = renderHook();
    hook.start();
    const preventDefault = vi.fn();
    harness.listeners.get('networkError')?.({ preventDefault });
    hook.finish();
    expect(preventDefault).toHaveBeenCalledOnce();
    expect(renderHook().failure?.unknownOutcome).toBe(true);
    expect(renderHook().start()).toBe(false);
    expect(renderHook().cooldownActive).toBe(false);
    expect(vi.getTimerCount()).toBe(0);
});
