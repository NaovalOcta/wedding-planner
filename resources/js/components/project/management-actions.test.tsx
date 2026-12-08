import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import ManageBudget from '@/pages/project/budget/budget-manage';
import ManageVendor from '@/pages/project/vendor/vendor-manage';
import type { BudgetPageProps } from '@/types/project/budget';
import type { WeddingVendorIndexProps } from '@/types/project/vendor';

const page = vi.hoisted(() => ({ props: {} as BudgetPageProps }));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => page,
    router: { get: vi.fn() },
}));
vi.mock('@/hooks/use-drawer-form', () => ({ useDrawerForm: () => ({ open: vi.fn() }) }));

const vendor: WeddingVendorIndexProps = {
    weddingId: '9007199254740993',
    vendors: {
        data: [],
        links: [],
        meta: { current_page: 1, last_page: 1, per_page: 15, total: 0, from: null, to: null },
    },
    filters: { q: '', sort: 'created_at', direction: 'desc', page: 1, per_page: 15 },
    defaults: { budget_category_id: null, booking_status: 'not_booked', priority: 'medium' },
    availableCategories: [],
    permissions: { create: true, create_custom_category: true },
};

test('the canonical Vendor create trigger is a named native button for an authorized actor', () => {
    const html = renderToStaticMarkup(<ManageVendor {...vendor} />);
    expect(html).toMatch(/<button[^>]*type="button"[^>]*>(?:(?!<\/button>).)*Tambah Vendor/s);

    const denied = renderToStaticMarkup(
        <ManageVendor {...vendor} permissions={{ ...vendor.permissions, create: false }} />,
    );
    expect(denied).not.toContain('Tambah Vendor');
});

test('the Budget create trigger uses a native disabled state and the footer counts visible rows', () => {
    page.props = {
        weddingId: '9007199254740993',
        availableCategories: [],
        budgets: [],
        expenses: [],
        budget: null,
        activeBudgetId: null,
        permissions: { create_budget: false, create_custom_category: false },
        summary: {
            total_estimated_budget: '0',
            total_expense: '0',
            remaining_budget: '0',
            is_over_budget: false,
            currency: 'IDR',
            known_paid_amount: '0',
            unknown_payment_expenses_count: 0,
            payment_data_complete: true,
            total_paid_amount: '0',
            remaining_payment: '0',
            budget_utilization_percentage: null,
            payment_progress_percentage: null,
        },
    };
    const html = renderToStaticMarkup(<ManageBudget />);
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>(?:(?!<\/button>).)*Tambah Budget/s);
    expect(html).toContain('Menampilkan 0 budget');
});
