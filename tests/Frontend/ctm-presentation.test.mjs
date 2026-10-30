import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    checklistProgress,
    dateOnly,
    timestamp,
    jakartaTimestampDate,
    visibleChecklists,
    visibleTasks,
    taskOrigin,
    jakartaDate,
} from '../../resources/js/lib/checklist-task.ts';
import { drawerDismissDecision } from '../../resources/js/lib/drawer-dismiss.ts';

void test('due dates retain their calendar day even in a negative timezone', () => {
    process.env.TZ = 'America/Los_Angeles';
    assert.equal(dateOnly('2026-10-25T00:00:00.000000Z'), '25 Okt 2026');
    assert.equal(dateOnly('2026-10-25'), '25 Okt 2026');
});

void test('task mutation origin is restricted to known pages and valid checklist identities', () => {
    assert.equal(taskOrigin('checklists/index'), 'checklists.index');
    assert.equal(taskOrigin('tasks/index'), 'tasks.index');
    assert.equal(taskOrigin('checklists/show', 42), 'checklists.show:42');
    assert.equal(taskOrigin('checklists/show', 0), null);
    assert.equal(taskOrigin('settings/profile', 42), null);
});

void test('task overdue filter excludes terminal and today tasks', () => {
    const task = (id, status, due_date) => ({
        id,
        title: `Task ${id}`,
        description: '',
        status,
        priority: 'low',
        due_date,
        created_at: '2026-10-01',
    });
    const rows = [
        task(1, 'todo', '2026-10-29'),
        task(2, 'completed', '2026-10-20'),
        task(3, 'in_progress', '2026-10-30'),
    ];
    assert.deepEqual(
        visibleTasks(rows, '', 'overdue', 'all', '2026-10-30').map(
            (row) => row.id,
        ),
        [1],
    );
});

void test('created and completed timestamps display the Jakarta calendar date', () => {
    assert.equal(jakartaTimestampDate('2026-10-30T16:59:59Z'), '30 Okt 2026');
    assert.equal(jakartaTimestampDate('2026-10-30T17:00:00Z'), '31 Okt 2026');
    assert.equal(jakartaTimestampDate(null), '—');
});

void test('drawer dismissal blocks pending saves and confirms dirty forms', () => {
    assert.equal(drawerDismissDecision(false, false), 'close');
    assert.equal(drawerDismissDecision(true, false), 'confirm');
    assert.equal(drawerDismissDecision(true, true), 'block');
    assert.equal(drawerDismissDecision(false, true), 'block');
});

void test('Jakarta business date changes at 17:00 UTC', () => {
    assert.equal(jakartaDate(new Date('2026-10-30T16:59:59Z')), '2026-10-30');
    assert.equal(jakartaDate(new Date('2026-10-30T17:00:00Z')), '2026-10-31');
});

void test('checklist filtering uses server summary and active priority matches', () => {
    const rows = [
        {
            id: 1,
            title: 'Catering',
            description: '',
            created_at: '2026-01-01',
            summary: {
                status: 'in_progress',
                active_priority: 'high',
                active_due_date: '2026-10-30',
                has_overdue: true,
                priority_matches: { high: true, medium: false, low: true },
            },
        },
        {
            id: 2,
            title: 'Venue',
            description: 'Indoor',
            created_at: '2026-01-02',
            summary: {
                status: 'completed',
                active_priority: null,
                active_due_date: null,
                has_overdue: false,
                priority_matches: { high: false, medium: false, low: false },
            },
        },
    ];
    assert.deepEqual(
        visibleChecklists(rows, '', 'low', 'all').map((row) => row.id),
        [1],
    );
    assert.deepEqual(
        visibleChecklists(rows, '', 'overdue', 'all').map((row) => row.id),
        [1],
    );
    assert.deepEqual(
        visibleChecklists(rows, 'indoor', 'completed', 'all').map(
            (row) => row.id,
        ),
        [2],
    );
});

void test('checklist sorting keeps null due dates last in either direction', () => {
    const row = (id, due) => ({
        id,
        title: `Item ${id}`,
        description: '',
        created_at: '2026-01-01',
        summary: {
            status: 'todo',
            active_priority: null,
            active_due_date: due,
            has_overdue: false,
            priority_matches: { high: false, medium: false, low: false },
        },
    });
    const rows = [row(1, null), row(2, '2026-10-31'), row(3, '2026-10-30')];
    assert.deepEqual(
        visibleChecklists(rows, '', 'all', 'due_date_asc').map(
            (item) => item.id,
        ),
        [3, 2, 1],
    );
    assert.deepEqual(
        visibleChecklists(rows, '', 'all', 'due_date_desc').map(
            (item) => item.id,
        ),
        [2, 3, 1],
    );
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
