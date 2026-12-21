import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import ExpensesForm from './expenses-form';
import type { BudgetDTO, ExpenseDTO } from '@/types/project/budget';

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        props: {
            weddingId: '9007199254740993',
            budgets: [
                {
                    id: '9007199254740995',
                    permissions: { update: true, delete: true },
                },
            ],
            vendorSelector: {
                data: [
                    {
                        id: '9007199254740999',
                        vendor_name: 'Vendor',
                        budget_category: { id: '1', name: 'Venue' },
                        booking_status: 'booked',
                        priority: 'low',
                    },
                ],
                links: [],
                meta: {
                    current_page: 1,
                    last_page: 1,
                    per_page: 20,
                    total: 1,
                    from: 1,
                    to: 1,
                },
            },
        },
    }),
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        errors: {},
        isDirty: false,
        processing: false,
        setData: vi.fn(),
        setError: vi.fn(),
        transform: vi.fn(),
        patch: vi.fn(),
        post: vi.fn(),
    }),
}));
vi.mock('@/lib/planning-cycle', () => ({
    usePlanningCycleVersion: () => '1',
}));

const budget = {
    id: '9007199254740995',
    permissions: { update: true, delete: true },
} as unknown as BudgetDTO;

function expense(overrides: Partial<ExpenseDTO> = {}): ExpenseDTO {
    return {
        id: '9007199254740997',
        name: 'Invoice',
        source: 'manual',
        mode: 'manual_unlinked',
        vendor_name: null,
        wedding_vendor_id: null,
        vendor: null,
        description: null,
        amount: '100',
        paid_amount: '0',
        expense_date: '2027-01-15',
        notes: null,
        permissions: { update: true, delete: true },
        obligation: { eligible: false, fingerprint: null, paid_amount: '0' },
        capabilities: {
            name: true,
            vendor: true,
            payee: true,
            amount: true,
            expense_date: true,
            paid_amount: true,
            description: true,
            notes: true,
            delete: false,
        },
        ...overrides,
    };
}

function render(value?: ExpenseDTO): string {
    return renderToStaticMarkup(
        <ExpensesForm
            budget={budget}
            expense={value}
            close={() => {}}
            complete={() => {}}
            isCurrent={() => true}
            setGuard={() => {}}
            token={1}
            protect={() => () => 'clean'}
        />,
    );
}

const tag = (html: string, element: 'input' | 'button', id: string): string => {
    const match = html.match(new RegExp(`<${element}[^>]*id="${id}"[^>]*>`));

    return match?.[0] ?? '';
};

const hasAttribute = (element: string, name: string): boolean =>
    new RegExp(`\\s${name}(=""|\\s|>)`).test(element);

test('Manual Unlinked exposes editable identity fields and the optional Description contract', () => {
    const html = render(expense({ mode: 'manual_unlinked' }));

    expect(html).toContain('Manual · Vendor bebas');
    expect(html).toContain('Description (opsional)');
    expect(hasAttribute(tag(html, 'input', 'name'), 'readOnly')).toBe(false);
    expect(hasAttribute(tag(html, 'input', 'amount'), 'readOnly')).toBe(false);
    expect(hasAttribute(tag(html, 'input', 'expense_date'), 'readOnly')).toBe(
        false,
    );
    expect(hasAttribute(tag(html, 'input', 'vendor_name'), 'readOnly')).toBe(
        false,
    );
    expect(
        hasAttribute(tag(html, 'button', 'wedding_vendor_id'), 'disabled'),
    ).toBe(false);
});

test('Manual Linked presents the Vendor and locks free-text payee', () => {
    const html = render(
        expense({
            mode: 'manual_linked',
            wedding_vendor_id: '9007199254740999',
            vendor_name: 'Vendor',
        }),
    );

    expect(html).toContain('Manual · Vendor tertaut');
    expect(hasAttribute(tag(html, 'input', 'vendor_name'), 'readOnly')).toBe(
        true,
    );
});

test('Auto Active uses server capabilities instead of client authority', () => {
    const html = render(
        expense({
            mode: 'auto_active',
            source: 'vendor_agreement',
            wedding_vendor_id: '9007199254740999',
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
        }),
    );

    expect(html).toContain('Otomatis · Kesepakatan Vendor');
    expect(hasAttribute(tag(html, 'input', 'name'), 'readOnly')).toBe(true);
    expect(hasAttribute(tag(html, 'input', 'amount'), 'readOnly')).toBe(true);
    expect(hasAttribute(tag(html, 'input', 'expense_date'), 'readOnly')).toBe(
        true,
    );
    expect(
        hasAttribute(tag(html, 'button', 'wedding_vendor_id'), 'disabled'),
    ).toBe(true);
    expect(hasAttribute(tag(html, 'input', 'paid_amount'), 'readOnly')).toBe(
        false,
    );
});

test('Cancelled and Historical modes keep distinct labels and locked identity', () => {
    const cancelled = render(
        expense({
            mode: 'auto_cancelled',
            source: 'vendor_agreement',
            capabilities: {
                ...expense().capabilities,
                name: false,
                vendor: false,
                payee: false,
                amount: false,
                expense_date: false,
            },
        }),
    );
    const historical = render(
        expense({
            mode: 'historical',
            source: 'historical_vendor_agreement',
            capabilities: {
                ...expense().capabilities,
                name: false,
                vendor: false,
                payee: false,
                amount: false,
                expense_date: false,
            },
        }),
    );

    expect(cancelled).toContain('Otomatis · Vendor dibatalkan');
    expect(historical).toContain('Historis · Kesepakatan Vendor');
    expect(hasAttribute(tag(cancelled, 'input', 'amount'), 'readOnly')).toBe(
        true,
    );
    expect(hasAttribute(tag(historical, 'input', 'amount'), 'readOnly')).toBe(
        true,
    );
});

test('unknown payment remains distinct from zero in the form', () => {
    const html = render(expense({ paid_amount: null }));

    expect(tag(html, 'input', 'paid_amount')).toContain(
        'placeholder="Belum diketahui"',
    );
    expect(html).toContain(
        'Kosong mempertahankan pembayaran yang belum diketahui',
    );
});
