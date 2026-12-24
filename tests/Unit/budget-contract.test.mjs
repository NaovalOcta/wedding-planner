import test from 'node:test';
import assert from 'node:assert/strict';
import {
    resourceId,
    normalizeMoneyInput,
    formatMoney,
    visibleBudgets,
    selectBudgetIds,
    reconcileBudgetSelection,
    categoryMutationTarget,
    progressWidth,
    localDate,
    expensePayload,
    expenseModeLabel,
    acceptExpenseEnvelope,
    createExpenseCache,
} from '../../resources/js/lib/budget.ts';

test('exact identities money and invalid inputs stay distinct', () => {
    assert.equal(resourceId('9007199254740993'), '9007199254740993');
    for (const value of [9007199254740992, '01', '0', '1e2'])
        assert.throws(() => resourceId(value));
    assert.equal(normalizeMoneyInput('1.000'), '1000');
    assert.equal(normalizeMoneyInput('000'), '0');
    for (const value of [
        '',
        '1.2',
        '1,5',
        '1e5',
        '1abc',
        '-1',
        '1000000000000000',
    ])
        assert.equal(normalizeMoneyInput(value), null);
    assert.equal(formatMoney('10999999999999989'), 'Rp10.999.999.999.999.989');
    assert.equal(formatMoney('-9999999999999990'), 'Rp-9.999.999.999.999.990');
    assert.equal(formatMoney('0'), 'Rp0');
    assert.equal(progressWidth('150.00'), '100%');
    assert.equal(progressWidth(null), '0%');
});
const rows = [
    {
        id: '9007199254740993',
        name: 'Venue',
        budget_category: { id: '2' },
        estimated_amount: '9999999999999999',
        total_paid_amount: null,
        remaining_budget: '-1',
        permissions: { delete: true },
    },
    {
        id: '2',
        name: 'venue',
        budget_category: { id: '3' },
        estimated_amount: '9999999999999998',
        total_paid_amount: '0',
        remaining_budget: '0',
        permissions: { delete: true },
    },
];
test('filters use category identities and sorts exact amounts with unknown payments last', () => {
    assert.equal(visibleBudgets(rows, 'VEN', '2', 'all')[0].id, rows[0].id);
    assert.equal(
        visibleBudgets(rows, '', 'all', 'estimated_amount_asc')[0].id,
        '2',
    );
    for (const direction of ['asc', 'desc'])
        assert.equal(
            visibleBudgets(rows, '', 'all', 'total_paid_' + direction).at(-1)
                .total_paid_amount,
            null,
        );
    assert.deepEqual(visibleBudgets(rows, 'missing', 'all', 'all'), []);
});
test('selection refuses 51 and never truncates select all', () => {
    const ids = Array.from({ length: 51 }, (_, i) => String(i + 1));
    assert.equal(selectBudgetIds([], ids).error, 'limit');
    assert.deepEqual(selectBudgetIds(['1'], ['2']).ids, ['2']);
    assert.equal(selectBudgetIds([], ids.slice(0, 50)).ids.length, 50);
});
test('date only and ordinary linked vendor edit preserve hidden fields and unknown payment', () => {
    assert.match(localDate(new Date(2026, 10, 3, 0, 1)), /^2026-11-03$/);
    const expense = {
        wedding_vendor_id: '9007199254740993',
        paid_amount: null,
        source: 'manual',
        name: 'Deposit',
        amount: '100',
        expense_date: '2020-02-29',
        description: 'Invoice',
        notes: null,
        vendor_name: 'Snapshot',
    };
    const data = expensePayload(
        {
            name: 'Deposit',
            wedding_vendor_id: '9007199254740993',
            vendor_name: 'Snapshot',
            description: 'Invoice',
            amount: '100',
            paid_amount: '',
            expense_date: '2020-02-29',
            notes: '',
        },
        expense,
    );
    assert.equal('wedding_vendor_id' in data, false);
    assert.equal('vendor_name' in data, false);
    assert.equal('paid_amount' in data, false);
    assert.equal('notes' in data, false);
    assert.equal(
        'paid_amount' in
            expensePayload(
                {
                    name: 'Deposit',
                    wedding_vendor_id: '',
                    vendor_name: '',
                    description: 'Invoice',
                    amount: '100',
                    paid_amount: '25',
                    expense_date: '2020-02-29',
                    notes: '',
                },
                {
                    wedding_vendor_id: null,
                    paid_amount: '25',
                    source: 'manual',
                    name: 'Deposit',
                    amount: '100',
                    expense_date: '2020-02-29',
                    description: 'Invoice',
                    notes: null,
                    vendor_name: null,
                },
            ),
        false,
    );
    assert.equal(
        expensePayload({
            name: 'Deposit',
            wedding_vendor_id: '',
            vendor_name: '',
            description: 'Invoice',
            amount: '100',
            paid_amount: '0',
            expense_date: '2020-02-29',
            notes: '',
        }).paid_amount,
        '0',
    );
    assert.equal(
        expensePayload({
            name: 'Deposit',
            wedding_vendor_id: '',
            vendor_name: '',
            description: 'Invoice',
            amount: '100',
            paid_amount: '',
            expense_date: '2020-02-29',
            notes: '',
        }).paid_amount,
        null,
    );
});
test('parent envelopes and request generations reject stale collapsed or switched results', () => {
    const envelope = {
        weddingId: '1',
        budget: { id: '2' },
        expenses: [],
        permissions: { create_expense: true },
    };
    assert.equal(acceptExpenseEnvelope(envelope, '1', '2'), true);
    assert.equal(acceptExpenseEnvelope(envelope, '1', '3'), false);
    const cache = createExpenseCache();
    const first = cache.begin('1', '2');
    const newer = cache.begin('1', '2');
    assert.equal(cache.current(first), false);
    assert.equal(cache.current(newer), true);
    cache.invalidate();
    assert.equal(cache.current(newer), false);
});
test('guarded drawer blocks pending dismissal and old completions while legacy callers close freely', () => {
    const guard = createDrawerGuard();
    const old = guard.open(true);
    guard.update(old, { dirty: true, pending: false });
    assert.equal(
        guard.close(old, () => false),
        false,
    );
    guard.update(old, { dirty: false, pending: true });
    assert.equal(
        guard.close(old, () => true),
        false,
    );
    guard.update(old, { dirty: false, pending: false });
    const next = guard.open(false);
    assert.equal(guard.complete(old), false);
    assert.equal(
        guard.close(next, () => false),
        true,
    );
});

import { createDrawerGuard } from '../../resources/js/lib/drawer-guard.ts';

test('changed filters and removed permissions permanently clear selection', () => {
    let state = { key: 'all', ids: ['1', '2'] };
    state = reconcileBudgetSelection(state, 'search', ['1']);
    assert.deepEqual(state.ids, []);
    state = reconcileBudgetSelection(state, 'all', ['1', '2']);
    assert.deepEqual(state.ids, []);
    state = { key: 'all', ids: ['1', '2'] };
    state = reconcileBudgetSelection(state, 'all', ['2']);
    assert.deepEqual(state.ids, ['2']);
    state = reconcileBudgetSelection(state, 'all', ['1', '2']);
    assert.deepEqual(state.ids, ['2']);
});

test('category rename retains editor target when the selected category changes', () => {
    const categories = [
        { id: '1', permissions: { update: true, delete: true } },
        { id: '2', permissions: { update: true, delete: false } },
    ];
    assert.equal(categoryMutationTarget(categories, '2', '1', false)?.id, '1');
    assert.equal(categoryMutationTarget(categories, '2', '1', true), undefined);
    assert.equal(
        categoryMutationTarget(categories, '2', '9', false),
        undefined,
    );
});

test('live drawer protection supersedes snapshots and reads synchronous pending changes', () => {
    const guard = createDrawerGuard();
    const token = guard.open(true);
    let state = 'dirty';
    guard.update(token, { dirty: true, pending: false });
    const cleanup = guard.protect(token, () => state);
    assert.equal(guard.close(token, () => false), false);
    state = 'pending';
    assert.equal(guard.close(token, () => assert.fail('Pending must skip confirmation')), false);
    state = 'clean';
    const replaced = guard.protect(token, () => state);
    cleanup();
    assert.equal(guard.getState(token), 'clean');
    replaced();
    assert.equal(guard.getState(token), 'dirty');
    guard.protect(token, () => state);
    assert.equal(guard.close(token, () => assert.fail('Reverted form must skip confirmation')), true);
});

test('confirmation rechecks pending and opening identity before discarding', () => {
    const guard = createDrawerGuard();
    const old = guard.open(true);
    const cleanup = guard.protect(old, () => 'dirty');
    assert.equal(guard.close(old, () => {
        guard.protect(old, () => 'pending');
        return true;
    }), false);
    guard.protect(old, () => 'dirty');
    let next;
    assert.equal(guard.close(old, () => {
        guard.complete(old);
        next = guard.open(true);
        guard.protect(next, () => 'dirty');
        return true;
    }), false);
    assert.notEqual(old, next);
    cleanup();
    guard.update(old, { dirty: false, pending: true });
    assert.equal(guard.complete(old), false);
    assert.equal(guard.close(old, () => true), false);
    assert.equal(guard.getState(next), 'dirty');
    assert.equal(guard.close(next, () => true), true);
});

test('expense payload follows mode authority for auto and historical rows', () => {
    const base = {
        name: 'Deposit',
        wedding_vendor_id: '',
        vendor_name: '',
        description: 'Invoice',
        amount: '100',
        paid_amount: '0',
        expense_date: '2020-02-29',
        notes: '',
    };
    const autoExpense = {
        id: '1',
        name: 'Auto',
        source: 'vendor_agreement',
        mode: 'auto_active',
        wedding_vendor_id: '9',
        vendor_name: 'Vendor',
        amount: '100',
        paid_amount: '0',
        expense_date: '2020-02-29',
        description: 'Invoice',
        notes: null,
        capabilities: {},
    };
    assert.deepEqual(expensePayload(base, autoExpense), {
        expected_cycle: '',
    });
    assert.deepEqual(
        expensePayload({ ...base, paid_amount: '25' }, autoExpense),
        { expected_cycle: '', paid_amount: '25' },
    );
    assert.deepEqual(
        expensePayload({ ...base, description: 'New purpose' }, autoExpense),
        { expected_cycle: '', description: 'New purpose' },
    );
    assert.deepEqual(
        expensePayload({ ...base, name: 'Ignored' }, autoExpense),
        { expected_cycle: '' },
    );

    const historical = {
        ...autoExpense,
        source: 'historical_vendor_agreement',
        mode: 'historical',
        paid_amount: null,
        wedding_vendor_id: null,
    };
    assert.deepEqual(
        expensePayload({ ...base, paid_amount: '' }, historical),
        { expected_cycle: '' },
    );
    assert.deepEqual(
        expensePayload({ ...base, paid_amount: '5' }, historical),
        { expected_cycle: '', paid_amount: '5' },
    );
});

test('expense envelope rejects spoofed modes and accepts unknown payment', () => {
    const envelope = {
        weddingId: '1',
        budget: { id: '2' },
        expenses: [
            {
                id: '3',
                name: 'Historical',
                source: 'historical_vendor_agreement',
                mode: 'historical',
                amount: '10',
                paid_amount: null,
                description: null,
                expense_date: '2027-01-15',
            },
        ],
        permissions: { create_expense: true },
    };
    assert.equal(acceptExpenseEnvelope(envelope, '1', '2'), true);
    assert.equal(
        acceptExpenseEnvelope(
            {
                ...envelope,
                expenses: [{ ...envelope.expenses[0], mode: 'spoofed' }],
            },
            '1',
            '2',
        ),
        false,
    );
    assert.equal(
        acceptExpenseEnvelope(
            {
                ...envelope,
                expenses: [{ ...envelope.expenses[0], source: 'spoofed' }],
            },
            '1',
            '2',
        ),
        false,
    );
});

test('expense mode labels distinguish Manual Auto Active Cancelled and Historical', () => {
    assert.equal(expenseModeLabel('manual_linked'), 'Manual');
    assert.equal(expenseModeLabel('manual_unlinked'), 'Manual');
    assert.equal(expenseModeLabel('auto_active'), 'Otomatis');
    assert.equal(expenseModeLabel('auto_cancelled'), 'Otomatis · Dibatalkan');
    assert.equal(expenseModeLabel('historical'), 'Historis');
});
