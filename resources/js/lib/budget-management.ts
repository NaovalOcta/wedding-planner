import type {
    MoneyString,
    BudgetDto,
    BudgetFormValues,
    BudgetCategoryDto,
    BudgetFieldKey,
    BudgetMutationPayload,
    CategoryMode,
    PayloadResult,
    ExpenseDto,
    ExpenseFormValues,
    ExpenseMutationPayload,
    ExpenseFieldKey,
} from '../types/project/budget';

export function parseMoneyInput(
    raw: string,
): { ok: true; value: MoneyString } | { ok: false; error: string } {
    const value = raw.replace(/^0+/, '') || '0';
    if (!/^[0-9]+$/.test(raw) || value.length > 15) {
        return {
            ok: false,
            error: 'Gunakan digit Rupiah utuh, maksimal 999999999999999.',
        };
    }
    return { ok: true, value };
}

export function formatIdr(value: MoneyString): string {
    const negative = value.startsWith('-');
    const digits = negative ? value.slice(1) : value;
    return `${negative ? '-' : ''}Rp ${digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}`;
}

export function formatExpenseDate(value: string): string {
    const [year, month, day] = value.split('-');
    return `${day}/${month}/${year}`;
}

const trim = (value: string): string =>
    value.replace(/^[\s\p{Z}]+|[\s\p{Z}]+$/gu, '');
const nullableText = (value: string): string | null =>
    trim(value) === '' ? null : value;

export function toBudgetFormValues(budget?: BudgetDto): BudgetFormValues {
    return {
        name: budget?.name ?? '',
        estimated_amount: budget?.estimated_amount ?? '',
        notes: budget?.notes ?? '',
        budget_category_id: budget ? String(budget.budget_category.id) : '',
        custom_category_name: '',
    };
}

export function toBudgetPayload(
    values: BudgetFormValues,
    mode: CategoryMode,
    categories: readonly BudgetCategoryDto[],
): PayloadResult<BudgetMutationPayload, BudgetFieldKey> {
    const errors: Partial<Record<BudgetFieldKey, string>> = {};
    const name = trim(values.name);
    if (!name || Array.from(name).length > 255) {
        errors.name = 'Isi nama Budget, maksimal 255 karakter.';
    }
    const money = parseMoneyInput(values.estimated_amount);
    if (!money.ok) {
        errors.estimated_amount = money.error;
    }
    const category = categories.find(
        (item) => String(item.id) === values.budget_category_id,
    );
    const customName = trim(values.custom_category_name);
    if (mode === 'none') {
        errors.budget_category_id = 'Pilih kategori atau buat kategori khusus.';
    }
    if (mode === 'persisted') {
        if (!category) {
            errors.budget_category_id = 'Pilih kategori yang tersedia.';
        }
        if (values.custom_category_name !== '') {
            errors.custom_category_name = 'Gunakan satu pilihan kategori.';
        }
    }
    if (mode === 'draft') {
        if (values.budget_category_id !== '') {
            errors.budget_category_id = 'Gunakan satu pilihan kategori.';
        }
        if (
            !customName ||
            Array.from(customName).length > 255 ||
            !/[\p{L}\p{N}]/u.test(customName)
        ) {
            errors.custom_category_name =
                'Isi nama kategori dengan huruf atau angka, maksimal 255 karakter.';
        }
    }
    if (Object.keys(errors).length > 0 || !money.ok) {
        return { ok: false, errors };
    }
    const common = {
        name,
        estimated_amount: money.value,
        notes: nullableText(values.notes),
    };
    if (mode === 'persisted' && category) {
        return {
            ok: true,
            payload: { ...common, budget_category_id: category.id },
        };
    }
    return {
        ok: true,
        payload: { ...common, custom_category_name: customName },
    };
}

export function validationMessage(value: unknown): string | undefined {
    if (typeof value === 'string') {
        return value || undefined;
    }
    if (
        Array.isArray(value) &&
        value.every((item) => typeof item === 'string')
    ) {
        return value.filter(Boolean).join(' ') || undefined;
    }
    return value == null || value === false
        ? undefined
        : 'Validasi gagal. Periksa kembali data.';
}

export function collectGeneralErrors(
    errors: Record<string, unknown>,
    fieldKeys: readonly string[],
): Record<string, string> {
    const general: Record<string, string> = {};
    for (const [key, value] of Object.entries(errors)) {
        const message = validationMessage(value);
        if (!fieldKeys.includes(key) && message) {
            general[key] = message;
        }
    }
    return general;
}

export function toExpenseFormValues(expense?: ExpenseDto): ExpenseFormValues {
    return {
        vendor_name: expense?.vendor_name ?? '',
        amount: expense?.amount ?? '',
        expense_date: expense?.expense_date ?? '',
        description: expense?.description ?? '',
        notes: expense?.notes ?? '',
    };
}

function validCalendarDate(value: string): boolean {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return false;
    }
    const [year, month, day] = value
        .split('-')
        .map((component) => Number(component));
    const leap = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
    const days = [31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    return (
        year >= 1 &&
        month >= 1 &&
        month <= 12 &&
        day >= 1 &&
        day <= days[month - 1]
    );
}

export function toExpensePayload(
    values: ExpenseFormValues,
    original?: ExpenseDto,
): PayloadResult<ExpenseMutationPayload, ExpenseFieldKey> {
    const errors: Partial<Record<ExpenseFieldKey, string>> = {};
    const money = parseMoneyInput(values.amount);
    if (!money.ok) {
        errors.amount = money.error;
    }
    if (!validCalendarDate(values.expense_date)) {
        errors.expense_date = 'Isi tanggal kalender yang valid (YYYY-MM-DD).';
    }
    const description = trim(values.description);
    if (!description) {
        errors.description = 'Deskripsi wajib diisi.';
    }
    const linked = original?.wedding_vendor_id != null;
    const vendorName = trim(values.vendor_name);
    if (!linked && Array.from(vendorName).length > 255) {
        errors.vendor_name = 'Nama Vendor maksimal 255 karakter.';
    }
    if (Object.keys(errors).length > 0 || !money.ok) {
        return { ok: false, errors };
    }
    const payload: ExpenseMutationPayload = {
        amount: money.value,
        expense_date: values.expense_date,
        description,
        notes: nullableText(values.notes),
    };
    if (!linked) {
        payload.vendor_name = vendorName || null;
    }
    return { ok: true, payload };
}
