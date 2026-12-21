import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import DropdownExpense from './dropdown-expense';
import type { BudgetDTO, ExpenseDTO } from '@/types/project/budget';

vi.mock('@inertiajs/react', () => ({
    router: { delete: vi.fn() },
    usePage: () => ({ props: { weddingId: '9007199254740993' } }),
}));
vi.mock('@/hooks/use-drawer-form', () => ({
    useDrawerForm: () => ({ open: vi.fn() }),
}));
vi.mock('@/lib/planning-cycle', () => ({
    usePlanningCycleVersion: () => '1',
}));
vi.mock('./expenses-form', () => ({ default: () => null }));

const budget = {
    id: '9007199254740995',
    total_paid_amount: null,
    remaining_payment: null,
    permissions: { update: true, delete: true },
} as unknown as BudgetDTO;

function expense(overrides: Partial<ExpenseDTO> = {}): ExpenseDTO {
    return {
        id: '9007199254740997',
        name: 'Canonical agreement',
        source: 'vendor_agreement',
        mode: 'auto_active',
        vendor_name: 'Vendor',
        wedding_vendor_id: '9007199254740999',
        vendor: null,
        description: null,
        amount: '100',
        paid_amount: '0',
        expense_date: '2027-01-15',
        notes: null,
        permissions: { update: true, delete: false },
        obligation: { eligible: false, fingerprint: null, paid_amount: '0' },
        capabilities: {
            name: false,
            vendor: false,
            payee: false,
            amount: false,
            expense_date: false,
            paid_amount: true,
            description: true,
            notes: true,
            delete: false,
        },
        ...overrides,
    };
}

function render(
    entry?: Parameters<typeof DropdownExpense>[0]['entry'],
): string {
    return renderToStaticMarkup(
        <table>
            <tbody>
                <DropdownExpense
                    budget={budget}
                    isExpanded
                    entry={entry}
                    retry={() => {}}
                    pending={false}
                    onPendingChange={() => {}}
                />
            </tbody>
        </table>,
    );
}

test('loading and error states are distinguishable from an empty list', () => {
    expect(render(undefined)).toContain('Memuat pengeluaran...');
    expect(render({ status: 'loading' })).toContain('Memuat pengeluaran...');
    const error = render({ status: 'error', error: 'Request failed' });
    expect(error).toContain('Request failed');
    expect(error).toContain('Coba lagi');
});

test('unknown payment is not displayed as zero', () => {
    const html = render({
        status: 'success',
        data: {
            weddingId: '9007199254740993',
            budget,
            expenses: [expense({ paid_amount: null })],
            permissions: { create_expense: true },
        },
    });

    expect(html).toContain('Data pembayaran belum lengkap');
    expect(html).not.toContain('Rp0');
});

test('four Expense mode labels are presented and unclassified Names stay explicit', () => {
    const html = render({
        status: 'success',
        data: {
            weddingId: '9007199254740993',
            budget,
            expenses: [
                expense({
                    id: '1',
                    mode: 'manual_linked',
                    source: 'manual',
                    name: null,
                }),
                expense({ id: '2', mode: 'manual_unlinked', source: 'manual' }),
                expense({ id: '3', mode: 'auto_active' }),
                expense({ id: '4', mode: 'auto_cancelled' }),
                expense({
                    id: '5',
                    mode: 'historical',
                    source: 'historical_vendor_agreement',
                    wedding_vendor_id: null,
                }),
            ],
            permissions: { create_expense: false },
        },
    });

    expect(html).toContain('Manual');
    expect(html).toContain('Otomatis');
    expect(html).toContain('Otomatis · Dibatalkan');
    expect(html).toContain('Historis');
    expect(html).toContain('Nama belum diklasifikasikan');
});

test('server permissions disable actions that are not offered', () => {
    const disabled = render({
        status: 'success',
        data: {
            weddingId: '9007199254740993',
            budget,
            expenses: [
                expense({ permissions: { update: false, delete: false } }),
            ],
            permissions: { create_expense: false },
        },
    });
    expect(disabled.match(/disabled=""/g)).toHaveLength(3);

    const enabled = render({
        status: 'success',
        data: {
            weddingId: '9007199254740993',
            budget,
            expenses: [
                expense({ permissions: { update: true, delete: true } }),
            ],
            permissions: { create_expense: true },
        },
    });
    expect(enabled.match(/disabled=""/g)).toBeNull();
});

test('successful empty data renders an empty state rather than loading', () => {
    const html = render({
        status: 'success',
        data: {
            weddingId: '9007199254740993',
            budget,
            expenses: [],
            permissions: { create_expense: false },
        },
    });

    expect(html).toContain('Belum ada item pembayaran.');
    expect(html).not.toContain('Memuat pengeluaran...');
});
