import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    formatIdr,
    formatExpenseDate,
    parseMoneyInput,
    toBudgetFormValues,
    toBudgetPayload,
    validationMessage,
    collectGeneralErrors,
    toExpenseFormValues,
    toExpensePayload,
} from '../../resources/js/lib/budget-management.ts';

const category = {
    id: 7,
    name: 'Venue',
    is_predefined: true,
    budgets_count: 0,
    expenses_count: 0,
    permissions: { update: false, delete: false },
};
const values = {
    name: 'Venue',
    estimated_amount: '00042',
    notes: ' ',
    budget_category_id: '7',
    custom_category_name: '',
};

test('budget form starts empty and prefill retains zero and persisted category ID', () => {
    assert.deepEqual(Object.values(toBudgetFormValues()), Array(5).fill(''));
    assert.deepEqual(
        toBudgetFormValues({
            name: 'Hall',
            estimated_amount: '0',
            notes: null,
            budget_category: category,
        }),
        {
            name: 'Hall',
            estimated_amount: '0',
            notes: '',
            budget_category_id: '7',
            custom_category_name: '',
        },
    );
});

test('budget payload whitelists fields and sends exactly one persisted selector', () => {
    assert.deepEqual(
        toBudgetPayload(
            {
                ...values,
                currency: 'usd',
                role: 'owner',
                payment_status: 'paid',
            },
            'persisted',
            [category],
        ),
        {
            ok: true,
            payload: {
                name: 'Venue',
                estimated_amount: '42',
                notes: null,
                budget_category_id: 7,
            },
        },
    );
    assert.deepEqual(
        toBudgetPayload(
            {
                ...values,
                budget_category_id: '',
                custom_category_name: 'Dekorasi',
            },
            'draft',
            [category],
        ),
        {
            ok: true,
            payload: {
                name: 'Venue',
                estimated_amount: '42',
                notes: null,
                custom_category_name: 'Dekorasi',
            },
        },
    );
});

test('category invariants reject none, unavailable IDs and inconsistent fields without changing input', () => {
    for (const [input, mode, key] of [
        [values, 'none', 'budget_category_id'],
        [
            { ...values, budget_category_id: '99' },
            'persisted',
            'budget_category_id',
        ],
        [
            { ...values, custom_category_name: 'Draft' },
            'persisted',
            'custom_category_name',
        ],
        [
            { ...values, custom_category_name: 'Draft' },
            'draft',
            'budget_category_id',
        ],
        [
            { ...values, budget_category_id: '', custom_category_name: '!!!' },
            'draft',
            'custom_category_name',
        ],
    ]) {
        const result = toBudgetPayload(input, mode, [category]);
        assert.equal(result.ok, false);
        assert.ok(result.errors[key]);
    }
});

test('budget retry rebuilds latest category, amount and text and preserves invalid raw input', () => {
    const first = toBudgetPayload(values, 'persisted', [category]);
    const edited = {
        ...values,
        name: 'Updated',
        estimated_amount: '999999999999999',
        budget_category_id: '',
        custom_category_name: 'New',
    };
    const second = toBudgetPayload(edited, 'draft', [category]);
    assert.notDeepEqual(second, first);
    assert.equal(second.payload.estimated_amount, '999999999999999');
    const raw = { ...values, estimated_amount: '1.5' };
    assert.equal(toBudgetPayload(raw, 'persisted', [category]).ok, false);
    assert.equal(raw.estimated_amount, '1.5');
    assert.equal(
        toBudgetPayload({ ...values, name: ' ' }, 'persisted', [category]).ok,
        false,
    );
    assert.equal(
        toBudgetPayload({ ...values, name: 'a'.repeat(256) }, 'persisted', [
            category,
        ]).ok,
        false,
    );
});

test('general validation preserves association and unexpected errors without duplicating field errors', () => {
    assert.equal(validationMessage(['First', 'Second']), 'First Second');
    assert.equal(
        validationMessage({ invalid: true }),
        'Validasi gagal. Periksa kembali data.',
    );
    assert.deepEqual(
        collectGeneralErrors(
            {
                name: 'Required',
                budget_category: ['Used'],
                surprise: 'Rejected',
            },
            ['name'],
        ),
        { budget_category: 'Used', surprise: 'Rejected' },
    );
});

test('financial presentation preserves large signed aggregates and zero', () => {
    assert.equal(
        formatIdr('900719925474099312345'),
        'Rp 900.719.925.474.099.312.345',
    );
    assert.equal(formatIdr('-999999999999999'), '-Rp 999.999.999.999.999');
    assert.equal(formatIdr('0'), 'Rp 0');
});

test('money accepts exact integer magnitude without repairing malformed input', () => {
    for (const raw of [
        '',
        '-1',
        '1.5',
        '1e3',
        '1.000',
        'Rp 100',
        ' 1',
        '1\n',
        '1\r',
        '1\u2028',
        '1000000000000000',
    ]) {
        assert.equal(parseMoneyInput(raw).ok, false, raw);
    }
    assert.deepEqual(parseMoneyInput('000999999999999999'), {
        ok: true,
        value: '999999999999999',
    });
    assert.deepEqual(parseMoneyInput('000'), { ok: true, value: '0' });
});

test('date presentation preserves calendar components without timezone conversion', () => {
    assert.equal(formatExpenseDate('2027-01-15'), '15/01/2027');
});

const expenseValues = {
    vendor_name: ' ',
    amount: '0000',
    expense_date: '2027-01-15',
    description: 'Invoice',
    notes: '',
};
test('expense payload preserves exact money and date and whitelists editable fields', () => {
    assert.deepEqual(Object.values(toExpenseFormValues()), Array(5).fill(''));
    assert.deepEqual(
        toExpensePayload({
            ...expenseValues,
            budget_id: 4,
            payment_status: 'paid',
            currency: 'usd',
        }),
        {
            ok: true,
            payload: {
                amount: '0',
                expense_date: '2027-01-15',
                description: 'Invoice',
                notes: null,
                vendor_name: null,
            },
        },
    );
});

test('linked expense omits vendor association and historical snapshot during unrelated edits', () => {
    const original = {
        id: 3,
        wedding_vendor_id: 42,
        vendor_name: 'Original',
        amount: '42',
        expense_date: '2027-01-15',
        description: 'Existing',
        notes: 'memo',
    };
    assert.deepEqual(toExpenseFormValues(original), {
        vendor_name: 'Original',
        amount: '42',
        expense_date: '2027-01-15',
        description: 'Existing',
        notes: 'memo',
    });
    assert.deepEqual(
        toExpensePayload(
            { ...expenseValues, vendor_name: 'changed' },
            original,
        ),
        {
            ok: true,
            payload: {
                amount: '0',
                expense_date: '2027-01-15',
                description: 'Invoice',
                notes: null,
            },
        },
    );
});

test('expense validates calendar dates, required description and optional manual name', () => {
    for (const date of [
        '',
        '2027-02-29',
        '2027-04-31',
        '0000-01-01',
        '2027-1-15',
        '2027-01-15\n',
    ]) {
        assert.equal(
            toExpensePayload({ ...expenseValues, expense_date: date }).ok,
            false,
            date,
        );
    }
    for (const date of ['2028-02-29', '1900-02-28', '2000-02-29']) {
        assert.equal(
            toExpensePayload({ ...expenseValues, expense_date: date }).ok,
            true,
            date,
        );
    }
    assert.equal(
        toExpensePayload({ ...expenseValues, description: ' ' }).errors
            .description.length > 0,
        true,
    );
    assert.equal(
        toExpensePayload({ ...expenseValues, vendor_name: 'x'.repeat(256) }).ok,
        false,
    );
    assert.equal(
        toExpensePayload({ ...expenseValues, amount: '1e3' }).ok,
        false,
    );
});
