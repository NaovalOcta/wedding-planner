import type {
    BudgetDTO,
    ExpenseDTO,
    ExpenseEnvelope,
} from '../types/project/budget';

export function expenseModeLabel(mode: ExpenseDTO['mode']): string {
    switch (mode) {
        case 'manual_linked':
        case 'manual_unlinked':
            return 'Manual';
        case 'auto_active':
            return 'Otomatis';
        case 'auto_cancelled':
            return 'Otomatis · Dibatalkan';
        case 'historical':
            return 'Historis';
    }
}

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
    name: string;
    vendor_name: string;
    wedding_vendor_id: string;
    description: string;
    amount: string;
    paid_amount: string;
    expense_date: string;
    notes: string;
};
export function expensePayload(
    draft: ExpenseDraft,
    expense?: ExpenseDTO,
    expectedCycle = '',
): Record<string, string | null> {
    const data: Record<string, string | null> = {
        expected_cycle: expectedCycle,
    };
    const isManual = !expense || expense.source === 'manual';
    const nextAmount =
        isManual && draft.amount !== expense?.amount
            ? normalizeMoneyInput(draft.amount)
            : (expense?.amount ?? normalizeMoneyInput(draft.amount));
    if (nextAmount === null)
        throw new Error('Isi jumlah pengeluaran dengan bilangan bulat yang valid.');

    if (expense?.paid_amount !== null && expense && draft.paid_amount === '')
        throw new Error('Pembayaran yang tercatat tidak dapat dikosongkan.');
    const paid = draft.paid_amount === '' ? null : normalizeMoneyInput(draft.paid_amount);
    if (draft.paid_amount !== '' && paid === null)
        throw new Error('Isi pembayaran dengan bilangan bulat yang valid.');
    const effectivePaid =
        draft.paid_amount === '' && expense?.paid_amount === null
            ? null
            : paid;
    if (effectivePaid !== null && BigInt(effectivePaid) > BigInt(nextAmount))
        throw new Error('Pembayaran tidak boleh melebihi jumlah pengeluaran.');

    if (isManual) {
        if (!expense || draft.name !== expense.name) data.name = draft.name;
        if (!expense || draft.amount !== expense.amount)
            data.amount = normalizeMoneyInput(draft.amount);
        if (!expense || draft.expense_date !== expense.expense_date)
            data.expense_date = draft.expense_date;

        const originalVendorId = expense?.wedding_vendor_id ?? '';
        if (!expense) {
            if (draft.wedding_vendor_id !== '')
                data.wedding_vendor_id = resourceId(draft.wedding_vendor_id);
            else data.vendor_name = draft.vendor_name || null;
        } else if (draft.wedding_vendor_id !== originalVendorId) {
            data.wedding_vendor_id = draft.wedding_vendor_id
                ? resourceId(draft.wedding_vendor_id)
                : null;
            if (draft.wedding_vendor_id === '')
                data.vendor_name = draft.vendor_name || null;
        } else if (
            draft.wedding_vendor_id === '' &&
            draft.vendor_name !== expense.vendor_name
        ) {
            data.vendor_name = draft.vendor_name || null;
        }
    }

    if (
        !expense ||
        (draft.paid_amount !== '' &&
            paid !== expense.paid_amount) ||
        (draft.paid_amount === '' && expense.paid_amount !== null)
    ) {
        data.paid_amount = draft.paid_amount === '' ? null : paid;
    }
    if (!expense || draft.description !== (expense.description ?? ''))
        data.description = draft.description || null;
    if (!expense || draft.notes !== (expense.notes ?? ''))
        data.notes = draft.notes || null;

    return data;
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
                    (expense.name === null ||
                        typeof expense.name === 'string') &&
                    ['manual', 'vendor_agreement', 'historical_vendor_agreement'].includes(
                        expense.source,
                    ) &&
                    [
                        'manual_linked',
                        'manual_unlinked',
                        'auto_active',
                        'auto_cancelled',
                        'historical',
                    ].includes(expense.mode) &&
                    typeof expense.amount === 'string' &&
                    /^\d+$/.test(expense.amount) &&
                    (expense.paid_amount === null ||
                        (typeof expense.paid_amount === 'string' &&
                            /^\d+$/.test(expense.paid_amount))) &&
                    (expense.description === null ||
                        typeof expense.description === 'string') &&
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
