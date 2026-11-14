import { renderToStaticMarkup } from 'react-dom/server';
import type { ReactNode } from 'react';
import { expect, test, vi } from 'vite-plus/test';
import WeddingResetDialog from '@/components/project/wedding/wedding-reset-dialog';
import {
    WEDDING_RESET_CONFIRMATION,
    weddingResetConfirmationMatches,
    weddingResetSubmitDisabled,
} from '@/lib/wedding-reset';

const { state } = vi.hoisted(() => ({
    state: {
        errors: {} as Record<string, string>,
        processing: false,
        confirmation: '',
        cycle: '1',
        post: vi.fn(),
    },
}));

const { dialogHarness } = vi.hoisted(() => ({
    dialogHarness: { open: true },
}));
vi.mock('@/components/ui/dialog', () => ({
    Dialog: ({ children, open = true }: { children: ReactNode; open?: boolean }) => {
        dialogHarness.open = open;
        return <>{children}</>;
    },
    DialogTrigger: ({ children }: { children: ReactNode }) => <>{children}</>,
    DialogContent: ({ children, className }: { children: ReactNode; className?: string }) =>
        dialogHarness.open ? <div role="dialog" className={className}>{children}</div> : null,
    DialogHeader: ({ children }: { children: ReactNode }) => <div>{children}</div>,
    DialogFooter: ({ children, className }: { children: ReactNode; className?: string }) => (
        <div className={['flex flex-col-reverse gap-2 sm:flex-row sm:justify-end', className].filter(Boolean).join(' ')}>{children}</div>
    ),
    DialogTitle: ({ children }: { children: ReactNode }) => <h2>{children}</h2>,
    DialogDescription: ({ children }: { children: ReactNode }) => <p>{children}</p>,
}));

vi.mock('@inertiajs/react', () => ({
    useForm: () => ({
        data: {
            confirmation: state.confirmation,
            expected_cycle: state.cycle,
        },
        errors: state.errors,
        processing: state.processing,
        setData: vi.fn(),
        post: state.post,
        resetAndClearErrors: vi.fn(),
    }),
}));

const props = (overrides: Partial<{
    canReset: boolean;
    resetTarget: string | null;
    expectedCycle: string;
    weddingName: string;
    defaultOpen: boolean;
}> = {}) => ({
    canReset: true,
    resetTarget: '/weddings/9007199254740993/reset',
    expectedCycle: '1',
    weddingName: 'Test Wedding',
    ...overrides,
});

test('entries with missing capability or target render nothing at all', () => {
    expect(renderToStaticMarkup(<WeddingResetDialog {...props({ canReset: false })} />)).not.toContain('Reset Wedding');
    expect(renderToStaticMarkup(<WeddingResetDialog {...props({ resetTarget: null })} />)).not.toContain('Reset Wedding');
    expect(renderToStaticMarkup(<WeddingResetDialog {...props({ expectedCycle: '' })} defaultOpen />)).toContain('disabled');
});

test('an owner with the server capability sees the destructive trigger', () => {
    const html = renderToStaticMarkup(<WeddingResetDialog {...props()} />);
    expect(html).toContain('Reset Wedding');
});

test('the dialog asks for the literal RESET and summarizes removals and preserved data', () => {
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('Reset Wedding');
    expect(html).toContain('Yang akan dihapus');
    expect(html).toContain('dibatalkan');
    expect(html).toContain('Tamu undangan, respon RSVP');
    expect(html).toContain('Yang tetap dipertahankan');
    expect(html).toContain('Membership Owner');
    expect(html).toContain('Akun pengguna dan sesi login');
    expect(html).toContain('Ketik “RESET” untuk melanjutkan');
});

test('the hidden cycle input carries the exact epoch so a lost-response retry keeps the same one', () => {
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('name="expected_cycle"');
    expect(html).toContain('value="1"');
});

test('the submit button stays disabled until the confirmation matches exactly', () => {
    expect(weddingResetConfirmationMatches(WEDDING_RESET_CONFIRMATION)).toBe(true);
    expect(weddingResetConfirmationMatches('reset')).toBe(false);
    expect(weddingResetConfirmationMatches(' Reset ')).toBe(false);
    expect(weddingResetConfirmationMatches('RESETX')).toBe(false);
    expect(weddingResetSubmitDisabled({ confirmation: '', expectedCycle: '1', processing: false })).toBe(true);
    expect(weddingResetSubmitDisabled({ confirmation: 'RESET', expectedCycle: '1', processing: false })).toBe(false);
    expect(weddingResetSubmitDisabled({ confirmation: 'RESET', expectedCycle: '', processing: false })).toBe(true);
    expect(weddingResetSubmitDisabled({ confirmation: 'RESET', expectedCycle: '1', processing: true })).toBe(true);

    const closed = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(closed).toMatch(/<button[^>]*type="submit"[^>]*disabled/);
});

test('a fully-typed confirmation enables the destructive action', () => {
    state.confirmation = 'RESET';
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).not.toMatch(/<button[^>]*type="submit"[^>]*disabled/);
    state.confirmation = '';
});

test('a pending submission blocks duplicate submits and reports progress truthfully', () => {
    state.confirmation = 'RESET';
    state.processing = true;
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toMatch(/<button[^>]*type="submit"[^>]*disabled/);
    expect(html).toContain('Mereset…');
    state.processing = false;
    state.confirmation = '';
});

test('a stale-cycle conflict from the server is rendered as the field error, not as success', () => {
    state.errors = { expected_cycle: 'The planning cycle has changed.' };
    state.confirmation = 'RESET';
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('The planning cycle has changed.');
    expect(html).not.toContain('berhasil');
    state.errors = {};
    state.confirmation = '';
});

test('a confirmation validation error is rendered next to the input', () => {
    state.errors = { confirmation: 'The confirmation field must be "RESET".' };
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('The confirmation field must be');
    expect(html).toContain('RESET');
    expect(html).toContain('aria-invalid="true"');
    state.errors = {};
});

test('the confirmation input opts out of autofill and stray browser behavior', () => {
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('autoComplete="off"');
    expect(html).toContain('autoCapitalize="characters"');
    expect(html).toContain('id="wedding-reset-confirmation"');
});

test('the footer keeps the cancel action reachable before confirmation', () => {
    const html = renderToStaticMarkup(<WeddingResetDialog {...props({ defaultOpen: true })} />);
    expect(html).toContain('Batal');
    expect(html).toContain('flex-col-reverse');
    expect(html).toContain('sm:flex-row');
});
