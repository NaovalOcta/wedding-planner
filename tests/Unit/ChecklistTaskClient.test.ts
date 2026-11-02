import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    compareIds,
    compareNullable,
    ChildReads,
    queryRecords,
    displayDate,
    registerAuthoritativeHistoryTargets,
} from '../../resources/js/lib/checklist-task.ts';
import type { ChecklistRead } from '../../resources/js/types/project/checklist';
import type { TaskRead } from '../../resources/js/types/project/task';

test('task queries order priorities and dates with exact deterministic ties', () => {
    const records = [
        {
            id: '9007199254740993',
            title: 'Same',
            priority: 'high',
            due_date: '2026-11-02',
        },
        {
            id: '9007199254740992',
            title: 'Same',
            priority: 'high',
            due_date: '2026-11-02',
        },
        { id: '2', title: 'Low', priority: 'low', due_date: '2026-11-01' },
    ].map((r) => ({
        ...r,
        status: 'todo',
        description: '',
        created_at: null,
    })) as TaskRead[];
    const ids = (sort: string) =>
        queryRecords(records, '', 'all', sort, '2026-11-01').map((r) => r.id);
    assert.deepEqual(ids('priority_desc'), [
        '9007199254740992',
        '9007199254740993',
        '2',
    ]);
    assert.deepEqual(ids('priority_asc'), [
        '2',
        '9007199254740992',
        '9007199254740993',
    ]);
    assert.deepEqual(ids('due_date_asc'), [
        '2',
        '9007199254740992',
        '9007199254740993',
    ]);
    assert.deepEqual(
        records.map((r) => r.id),
        ['9007199254740993', '9007199254740992', '2'],
    );
});

test('checklist filters use active existential matches and null summaries sort last', () => {
    const records = [
        {
            id: '1',
            title: 'Terminal',
            summary: {
                active_priority: null,
                active_due_date: null,
                priority_matches: { high: false, low: false },
                has_overdue: false,
            },
        },
        {
            id: '2',
            title: 'Active',
            summary: {
                active_priority: 'high',
                active_due_date: '2026-11-01',
                priority_matches: { high: true, low: true },
                has_overdue: true,
            },
        },
    ] as unknown as ChecklistRead[];
    for (const filter of ['low', 'high', 'overdue']) {
        assert.deepEqual(
            queryRecords(records, '', filter, 'all', '2026-11-02').map(
                (r) => r.id,
            ),
            ['2'],
        );
    }
    for (const sort of [
        'priority_asc',
        'priority_desc',
        'due_date_asc',
        'due_date_desc',
    ]) {
        assert.deepEqual(
            queryRecords(records, '', 'all', sort, '2026-11-02').map(
                (r) => r.id,
            ),
            ['2', '1'],
        );
    }
});

test('task overdue excludes terminal and today while search is case insensitive', () => {
    const records = ['todo', 'in_progress', 'completed', 'cancelled'].map(
        (status, i) => ({
            id: String(i + 1),
            title: 'Rencana',
            description: 'Vendor BUNGA',
            status,
            priority: 'low',
            due_date: '2026-11-01',
            created_at: null,
        }),
    ) as TaskRead[];
    assert.equal(
        queryRecords(records, '', 'overdue', 'all', '2026-11-01').length,
        0,
    );
    assert.deepEqual(
        queryRecords(records, 'bunga', 'overdue', 'all', '2026-11-02').map(
            (r) => r.id,
        ),
        ['1', '2'],
    );
    assert.equal(
        queryRecords(records, 'missing', 'all', 'all', '2026-11-02').length,
        0,
    );
    assert.equal(
        displayDate('2026-11-01T17:00:00Z'),
        displayDate('2026-11-02'),
    );
    assert.equal(displayDate(null), '━');
});

test('cache invalidation aborts every parent and allows retry after failure', async () => {
    const reads = new ChildReads<string>(() => {});
    let signal: AbortSignal | undefined;
    const pending = reads.load('parent', async (current) => {
        signal = current;
        await new Promise<void>((resolve) =>
            current.addEventListener('abort', () => resolve()),
        );
        return 'obsolete';
    });
    reads.clear();
    await pending;
    assert.equal(signal?.aborted, true);
    assert.equal(reads.entries.size, 0);
    await reads.load('parent', async () => {
        throw new Error('temporary');
    });
    assert.equal(reads.entries.get('parent')?.state, 'error');
    await reads.load('parent', async () => 'fresh');
    assert.equal(reads.entries.get('parent')?.data, 'fresh');
});

test('decimal identifiers and descending nulls remain exact', () => {
    assert.equal(compareIds('9007199254740993', '9007199254740992'), 1);
    assert.equal(compareNullable(null, '2026-01-01', -1), 1);
    assert.equal(compareNullable('2026-01-01', null, -1), -1);
});
test('obsolete read success cannot overwrite replacement entry', async () => {
    let finish: (value: unknown) => void = () => {};
    const delayed = new Promise((resolve) => {
        finish = resolve;
    });
    const reads = new ChildReads(() => {});
    const old = reads.load('a', () => delayed);
    reads.clear();
    await reads.load('a', async () => 'new');
    finish('old');
    await old;
    assert.equal(reads.entries.get('a')?.data, 'new');
});
test('concurrent parent reads are independent and repeated loads deduplicate', async () => {
    const reads = new ChildReads(() => {});
    let calls = 0;
    await Promise.all([
        reads.load('a', async () => {
            calls++;
            return 'a';
        }),
        reads.load('a', async () => {
            calls++;
            return 'wrong';
        }),
        reads.load('b', async () => 'b'),
    ]);
    assert.equal(calls, 1);
    assert.equal(reads.entries.get('a')?.data, 'a');
    assert.equal(reads.entries.get('b')?.data, 'b');
    reads.clear();
    assert.equal(reads.entries.size, 0);
});

test('obsolete errors cannot replace successful newer reads', async () => {
    let rejectOld: (error: Error) => void = () => {};
    const old = new Promise((_resolve, reject) => {
        rejectOld = reject;
    });
    const reads = new ChildReads(() => {});
    const waiting = reads.load('a', () => old);
    reads.clear();
    await reads.load('a', async () => 'fresh');
    rejectOld(new Error('old failure'));
    await waiting;
    assert.equal(reads.entries.get('a')?.state, 'loaded');
    assert.equal(reads.entries.get('a')?.data, 'fresh');
});

test('history restoration performs a new GET only for registered CTM targets', () => {
    let handler:
        | ((event: { stopImmediatePropagation: () => void }) => void)
        | undefined;
    let reloads = 0,
        stopped = 0;
    const location = {
        origin: 'http://ctm.test',
        pathname: '/weddings/9007199254740993/checklists',
        reload() {
            reloads++;
        },
    };
    Object.assign(globalThis, {
        window: {
            location,
            addEventListener(
                name: string,
                callback: typeof handler,
                options: { capture: boolean },
            ) {
                assert.equal(name, 'popstate');
                assert.equal(options.capture, true);
                handler = callback;
            },
        },
    });
    try {
        registerAuthoritativeHistoryTargets([
            '/weddings/9007199254740993/checklists',
        ]);
        handler?.({
            stopImmediatePropagation() {
                stopped++;
            },
        });
        assert.equal(reloads, 1);
        assert.equal(stopped, 1);
        location.pathname = '/settings/profile';
        handler?.({
            stopImmediatePropagation() {
                stopped++;
            },
        });
        assert.equal(reloads, 1);
        assert.equal(stopped, 1);
    } finally {
        delete (globalThis as any).window;
    }
});
