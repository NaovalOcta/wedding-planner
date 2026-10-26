import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    checklistProgress,
    dateOnly,
    timestamp,
} from '../../resources/js/lib/checklist-task.ts';

void test('due dates retain their calendar day even in a negative timezone', () => {
    process.env.TZ = 'America/Los_Angeles';
    assert.equal(dateOnly('2026-10-25T00:00:00.000000Z'), '25 Okt 2026');
    assert.equal(dateOnly('2026-10-25'), '25 Okt 2026');
});

void test('missing and invalid dates display a dash', () => {
    assert.equal(dateOnly(null), '—');
    assert.equal(dateOnly('invalid'), '—');
    assert.equal(timestamp(null), '—');
    assert.equal(timestamp('invalid'), '—');
});

void test('empty checklist has no completion percentage', () => {
    assert.equal(checklistProgress(0, 0), 'Belum ada Task');
});

void test('progress includes every task in the denominator', () => {
    assert.equal(checklistProgress(1, 2), '1/2 Tasks (50%)');
    assert.equal(checklistProgress(0, 3), '0/3 Tasks (0%)');
    assert.equal(checklistProgress(3, 3), '3/3 Tasks (100%)');
});
