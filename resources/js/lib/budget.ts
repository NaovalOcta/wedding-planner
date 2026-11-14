import type {
    BudgetDTO,
    ExpenseDTO,
    ExpenseEnvelope,
} from '../types/project/budget';

export function resourceId(value: unknown): string {
    if (
        typeof value !== 'string' ||
        !/^[1-9]\d*$/.test(value) ||
        BigInt(value) > 9223372036854775807n
    ) {
        throw new Error('Identitas tidak valid.');
    }
    return value;
}

export function normalizeMoneyInput(value: string): string | null {
    if (!/^(?:\d+|[1-9]\d{0,2}(?:\.\d{3})+)$/.test(value)) return null;
    const digits = value.replaceAll('.', '').replace(/^0+(?=\d)/, '');
    return digits.length <= 15 ? digits : null;
}

export function formatMoney(value: string | null): string {
    if (value === null) return 'Data pembayaran belum lengkap';
    return `Rp${value.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

export function progressWidth(value: string | null): string {
    if (value === null) return '0%';
    return BigInt(value.split('.')[0]) >= 100n ? '100%' : `${value}%`;
}

export function localDate(date = new Date()): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

export function displayDate(value: string): string {
    const [year, month, day] = value.split('-');
    return `${day} ${['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][Number(month) - 1]} ${year}`;
}

const compareInteger = (a: string, b: string): number =>
    BigInt(a) < BigInt(b) ? -1 : BigInt(a) > BigInt(b) ? 1 : 0;
const names = new Intl.Collator('id', { sensitivity: 'base' });

export function visibleBudgets(
    rows: BudgetDTO[],
    search: string,
    category: string,
    sort: string,
): BudgetDTO[] {
    const result = rows.filter(
        (row) =>
            row.name
                .toLocaleLowerCase('id')
                .includes(search.trim().toLocaleLowerCase('id')) &&
            (category === 'all' || row.budget_category.id === category),
    );
    if (sort === 'all') return result;
    const descending = sort.endsWith('_desc');
    const field = sort.replace(/_(asc|desc)$/, '');
    return result.sort((a, b) => {
        let compared = 0;
        if (field === 'name') compared = names.compare(a.name, b.name);
        else {
            const key =
                field === 'total_paid'
                    ? 'total_paid_amount'
                    : field === 'remaining_amount'
                      ? 'remaining_budget'
                      : 'estimated_amount';
            const left = a[key],
                right = b[key];
            if (left === null || right === null) {
                if (left !== right) return left === null ? 1 : -1;
            } else compared = compareInteger(left, right);
        }
        return (
            (descending ? -compared : compared) || compareInteger(a.id, b.id)
        );
    });
}

export function selectBudgetIds(
    current: string[],
    targets: string[],
): { ids: string[]; error?: 'limit' } {
    const ids = [...new Set(targets.map(resourceId))];
    return ids.length > 50 ? { ids: current, error: 'limit' } : { ids };
}

export function reconcileBudgetSelection(
    state: { key: string; ids: string[] },
    key: string,
    eligible: string[],
): { key: string; ids: string[] } {
    if (state.key !== key) return { key, ids: [] };
    const ids = state.ids.filter((id) => eligible.includes(id));
    return ids.length === state.ids.length ? state : { key, ids };
}

export function categoryMutationTarget<
    T extends { id: string; permissions: { update: boolean; delete: boolean } },
>(
    categories: T[],
    selected: string,
    editing: string | null,
    deleting: boolean,
): T | undefined {
    const target = categories.find(
        (category) => category.id === (deleting ? selected : editing),
    );
    return target?.permissions[deleting ? 'delete' : 'update']
        ? target
        : undefined;
}

export type ExpenseDraft = {
    vendor_name: string;
    description: string;
    amount: string;
    paid_amount: string;
    expense_date: string;
};
export function expensePayload(
    draft: ExpenseDraft,
    expense?: Pick<ExpenseDTO, 'wedding_vendor_id' | 'paid_amount'>,
    expectedCycle = '',
): Record<string, string | null> {
    const amount = normalizeMoneyInput(draft.amount);
    const paid = normalizeMoneyInput(draft.paid_amount);
    if (
        amount === null ||
        (paid === null &&
            !(expense?.paid_amount === null && draft.paid_amount === ''))
    )
        throw new Error(
            'Isi jumlah pengeluaran dan pembayaran dengan bilangan bulat yang valid.',
        );
    if (paid !== null && BigInt(paid) > BigInt(amount))
        throw new Error('Pembayaran tidak boleh melebihi jumlah pengeluaran.');
    return {
        expected_cycle: expectedCycle,
        amount,
        description: draft.description,
        expense_date: draft.expense_date,
        ...(!expense?.wedding_vendor_id
            ? { vendor_name: draft.vendor_name || null }
            : {}),
        ...(paid !== null && (!expense || paid !== expense.paid_amount)
            ? { paid_amount: paid }
            : {}),
    };
}

export function acceptExpenseEnvelope(
    value: unknown,
    wedding: string,
    budget: string,
): value is ExpenseEnvelope {
    if (!value || typeof value !== 'object') return false;
    const data = value as ExpenseEnvelope;
    try {
        return (
            data.weddingId === resourceId(wedding) &&
            data.budget?.id === resourceId(budget) &&
            Array.isArray(data.expenses) &&
            data.expenses.every(
                (expense) =>
                    resourceId(expense.id) &&
                    typeof expense.amount === 'string' &&
                    /^\d+$/.test(expense.amount) &&
                    (expense.paid_amount === null ||
                        (typeof expense.paid_amount === 'string' &&
                            /^\d+$/.test(expense.paid_amount))) &&
                    typeof expense.description === 'string' &&
                    /^\d{4}-\d{2}-\d{2}$/.test(expense.expense_date),
            ) &&
            typeof data.permissions?.create_expense === 'boolean'
        );
    } catch {
        return false;
    }
}

export function createExpenseCache() {
    let epoch = 0;
    const generations = new Map<string, number>();
    return {
        begin(wedding: string, budget: string) {
            const key = `${resourceId(wedding)}:${resourceId(budget)}`;
            const generation = (generations.get(key) ?? 0) + 1;
            generations.set(key, generation);
            return { key, generation, epoch };
        },
        current(token: { key: string; generation: number; epoch: number }) {
            return (
                token.epoch === epoch &&
                generations.get(token.key) === token.generation
            );
        },
        invalidate() {
            epoch++;
            generations.clear();
        },
    };
}
