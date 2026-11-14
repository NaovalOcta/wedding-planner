import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';
registerHooks({
    resolve(specifier, context, nextResolve) {
        return nextResolve(
            specifier === './budget'
                ? './budget.ts'
                : specifier.endsWith('/wayfinder')
                  ? `${specifier}/index.ts`
                  : specifier,
            context,
        );
    },
});
const {
    vendorMoney,
    vendorDate,
    vendorQuery,
    vendorPayload,
    vendorSelection,
    vendorRecovery,
    vendorRange,
} = await import('../../resources/js/lib/wedding-vendor.ts');

test('vendor range uses server totals and avoids a false empty state during recovery', () => {
    assert.equal(
        vendorRange({ from: 1, to: 15, total: 87 }),
        'Menampilkan 1–15 dari 87 Vendor',
    );
    assert.equal(
        vendorRange({ from: 31, to: 37, total: 37 }),
        'Menampilkan 31–37 dari 37 Vendor',
    );
    assert.equal(
        vendorRange({ from: null, to: null, total: 0 }),
        'Menampilkan 0 dari 0 Vendor',
    );
    assert.equal(
        vendorRange({ from: null, to: null, total: 37 }),
        'Menampilkan data dari 37 Vendor',
    );
});

test('Vendor display distinguishes zero null and absent audit dates', () => {
    assert.equal(vendorMoney('0'), 'Rp0');
    assert.equal(vendorMoney('999999999999999'), 'Rp999.999.999.999.999');
    assert.equal(vendorMoney(null), '—');
    assert.equal(vendorDate(null), '—');
    assert.equal(vendorDate('invalid'), '—');
});

test('query metadata keeps exact category identifiers and only canonical keys', () => {
    assert.equal(
        vendorQuery({
            q: 'Melati 日本',
            budget_category_id: '9007199254740993',
            page: 2,
            per_page: 30,
        }),
        'q=Melati+%E6%97%A5%E6%9C%AC&budget_category_id=9007199254740993&page=2&per_page=30',
    );
});

test('partial payload preserves omitted fields and sends explicit null and zero', () => {
    const original = {
        vendor_name: 'Melati',
        category: '9007199254740993',
        custom_category_name: '',
        booking_status: 'booked',
        priority: 'high',
        agreed_price: '100',
        contact_person: '',
        phone_number: '0812',
        email: '',
        notes: 'Keep',
    };
    assert.deepEqual(
        vendorPayload({ ...original, notes: '', agreed_price: '0' }, original),
        { expected_cycle: '', agreed_price: '0', notes: null },
    );
    assert.deepEqual(
        vendorPayload(
            { ...original, notes: '', agreed_price: '0' },
            original,
            '7',
        ),
        { expected_cycle: '7', agreed_price: '0', notes: null },
    );
    assert.deepEqual(
        vendorPayload(
            {
                ...original,
                category: '__draft__',
                custom_category_name: 'Music',
            },
            original,
        ),
        { expected_cycle: '', custom_category_name: 'Music' },
    );
});

test('selection keeps adjacent exact IDs and refuses a silent subset above fifty', () => {
    assert.deepEqual(
        vendorSelection([], ['9007199254740992', '9007199254740993']),
        ['9007199254740992', '9007199254740993'],
    );
    assert.deepEqual(
        vendorSelection(
            ['9'],
            Array.from({ length: 51 }, (_, i) => String(i + 1)),
        ),
        ['9'],
    );
    assert.throws(() => vendorSelection([], ['9223372036854775808']));
});

test('out of range pagination recovers once without replaying a mutation', () => {
    assert.equal(vendorRecovery(999, 3, false), 3);
    assert.equal(vendorRecovery(3, 2, true), null);
    assert.equal(vendorRecovery(1, 1, false), null);
    assert.equal(vendorRecovery(2, 1, false), 1);
});

test('generated Vendor helpers retain exact string route arguments including compatibility Show', async () => {
    const { index, show, update, destroy, bulkDestroy } =
        await import('../../resources/js/actions/App/Http/Controllers/WeddingVendorController.ts');
    const args = {
        wedding: '9007199254740992',
        weddingVendor: '9007199254740993',
    };
    assert.equal(
        index.url({ wedding: args.wedding }),
        '/weddings/9007199254740992/vendors',
    );
    for (const helper of [show, update, destroy])
        assert.equal(
            helper.url(args),
            '/weddings/9007199254740992/vendors/9007199254740993',
        );
    assert.equal(
        bulkDestroy.url({ wedding: args.wedding }),
        '/weddings/9007199254740992/vendors/bulk',
    );
});
