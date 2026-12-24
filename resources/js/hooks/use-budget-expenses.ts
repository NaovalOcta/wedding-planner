import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { useCallback, useEffect, useRef, useState } from 'react';
import { show } from '@/actions/App/Http/Controllers/BudgetController';
import {
    acceptExpenseEnvelope,
    createExpenseCache,
    resourceId,
} from '@/lib/budget';
import type { BudgetPageProps, ExpenseEnvelope } from '@/types/project/budget';

export type ExpenseEntry = {
    status: 'loading' | 'success' | 'error';
    data?: ExpenseEnvelope;
    error?: string;
};

export function useBudgetExpenses(page: BudgetPageProps) {
    const [expandedIds, setExpandedIds] = useState<string[]>([]);
    const expanded = useRef(new Set<string>());
    const [entries, setEntries] = useState<Record<string, ExpenseEntry>>({});
    const entriesRef = useRef<Record<string, ExpenseEntry>>({});
    const requests = useRef(new Map<string, AbortController>());
    const generations = useRef(createExpenseCache());
    const wedding = resourceId(page.weddingId);
    const put = useCallback((id: string, entry: ExpenseEntry) => {
        entriesRef.current = { ...entriesRef.current, [id]: entry };
        setEntries(entriesRef.current);
    }, []);
    const load = useCallback(
        async (id: string) => {
            requests.current.get(id)?.abort();
            const controller = new AbortController();
            requests.current.set(id, controller);
            const token = generations.current.begin(wedding, id);
            put(id, { status: 'loading' });
            try {
                const response = await fetch(
                    withStringRouteIds(show.url)({ wedding, budget: id }),
                    {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                        cache: 'no-store',
                        signal: controller.signal,
                    },
                );
                if (!response.ok)
                    throw new Error(
                        [401, 403, 404].includes(response.status)
                            ? 'Akses pengeluaran tidak tersedia. Muat ulang halaman.'
                            : 'Pengeluaran gagal dimuat. Coba lagi.',
                    );
                if (
                    !response.headers
                        .get('Content-Type')
                        ?.includes('application/json')
                )
                    throw new Error(
                        'Sesi berubah. Muat ulang halaman untuk melanjutkan.',
                    );
                const data: unknown = await response.json();
                if (!acceptExpenseEnvelope(data, wedding, id))
                    throw new Error(
                        'Data pengeluaran tidak cocok dengan Budget.',
                    );
                if (
                    generations.current.current(token) &&
                    expanded.current.has(id) &&
                    !controller.signal.aborted
                )
                    put(id, { status: 'success', data });
            } catch (error) {
                if (
                    generations.current.current(token) &&
                    expanded.current.has(id) &&
                    !controller.signal.aborted
                )
                    put(id, {
                        status: 'error',
                        error:
                            error instanceof Error
                                ? error.message
                                : 'Pengeluaran gagal dimuat.',
                    });
            } finally {
                if (requests.current.get(id) === controller)
                    requests.current.delete(id);
            }
        },
        [wedding, put],
    );
    useEffect(() => {
        const generationState = generations.current;
        const activeRequests = requests.current;
        generationState.invalidate();
        requests.current.forEach((controller) => controller.abort());
        requests.current.clear();
        const ids = new Set(page.budgets.map((row) => row.id));
        expanded.current = new Set(
            [...expanded.current].filter((id) => ids.has(id)),
        );
        entriesRef.current = {};
        if (
            page.activeBudgetId &&
            page.budget &&
            ids.has(page.activeBudgetId)
        ) {
            expanded.current.add(page.activeBudgetId);
            entriesRef.current[page.activeBudgetId] = {
                status: 'success',
                data: {
                    weddingId: wedding,
                    budget: page.budget,
                    expenses: page.expenses,
                    permissions: {
                        create_expense: !!page.permissions.create_expense,
                    },
                },
            };
        }
        setExpandedIds([...expanded.current]);
        setEntries(entriesRef.current);
        expanded.current.forEach((id) => {
            if (!entriesRef.current[id]) void load(id);
        });
        return () => {
            generationState.invalidate();
            activeRequests.forEach((controller) => controller.abort());
            activeRequests.clear();
        };
    }, [
        page.budgets,
        page.activeBudgetId,
        page.budget,
        page.expenses,
        page.permissions.create_expense,
        wedding,
        load,
    ]);
    const toggle = (id: string) => {
        if (expanded.current.has(id)) {
            expanded.current.delete(id);
            requests.current.get(id)?.abort();
            generations.current.begin(wedding, id);
        } else {
            expanded.current.add(id);
            if (entriesRef.current[id]?.status !== 'success') void load(id);
        }
        setExpandedIds([...expanded.current]);
    };
    return {
        expandedIds,
        entries,
        toggle,
        retry: (id: string) => {
            if (expanded.current.has(id)) void load(id);
        },
    };
}
