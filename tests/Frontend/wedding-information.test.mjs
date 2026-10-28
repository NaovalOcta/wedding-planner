import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    toWeddingFormValues,
    toWeddingPayload,
} from '../../resources/js/lib/wedding-information.ts';

const persisted = {
    wedding_name: 'Rani & Dimas',
    bride_name: 'Rani',
    groom_name: 'Dimas',
    wedding_date: '2027-01-01',
    wedding_end_date: '2027-01-02',
    venue: 'Gedung Mawar',
    city: 'Bandung',
    address: 'Jl. Mawar 1',
    description: null,
    initial_guest_count: 0,
};

void test('onboarding starts with ten empty inputs without retaining previous form values', () => {
    const empty = toWeddingFormValues();
    assert.deepEqual(Object.values(empty), Array(10).fill(''));
    empty.wedding_name = 'Unsaved';
    assert.equal(toWeddingFormValues().wedding_name, '');
});

void test('information edit prefills calendar dates and preserves zero', () => {
    process.env.TZ = 'America/Los_Angeles';
    const form = toWeddingFormValues(persisted);
    assert.equal(form.wedding_date, '2027-01-01');
    assert.equal(form.wedding_end_date, '2027-01-02');
    assert.equal(form.description, '');
    assert.equal(form.initial_guest_count, '0');
    assert.deepEqual(toWeddingPayload(form), {
        ...persisted,
        initial_guest_count: '0',
    });
});

void test('optional blanks become null while required blanks remain for validation', () => {
    const payload = toWeddingPayload({
        ...toWeddingFormValues(),
        description: '   ',
    });
    assert.equal(payload.description, null);
    assert.equal(payload.initial_guest_count, null);
    assert.equal(payload.venue, '');
    assert.equal(payload.city, '');
    assert.equal(payload.address, '');
});

void test('cleared optional values never recover persisted values', () => {
    const form = toWeddingFormValues({
        ...persisted,
        description: 'Old',
        initial_guest_count: 500,
    });
    form.description = '';
    form.initial_guest_count = '';
    assert.equal(toWeddingPayload(form).description, null);
    assert.equal(toWeddingPayload(form).initial_guest_count, null);
    assert.equal(
        toWeddingFormValues({ ...persisted, initial_guest_count: null })
            .initial_guest_count,
        '',
    );
});

void test('payload whitelists editable fields even if system values reach the form object', () => {
    const payload = toWeddingPayload({
        ...toWeddingFormValues(persisted),
        id: 18,
        status: 'Cancelled',
        onboarding_status: 'completed',
        owner_id: 4,
        role: 'owner',
        rsvp_deadline_days_before: 1,
        deleted_at: 'today',
    });
    assert.deepEqual(
        Object.keys(payload).sort(),
        Object.keys(persisted).sort(),
    );
});

void test('invalid guest counts and reversed dates are not silently changed', () => {
    for (const count of ['-1', '2.5', 'abc']) {
        const payload = toWeddingPayload({
            ...toWeddingFormValues(persisted),
            initial_guest_count: count,
            wedding_end_date: '2026-01-01',
        });
        assert.equal(payload.initial_guest_count, count);
        assert.equal(payload.wedding_end_date, '2026-01-01');
    }
});
