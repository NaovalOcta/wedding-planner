import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

type Filters = Record<string, string | number | null>;
type ListingSort = 'all' | 'name_asc' | 'name_desc' | 'newest' | 'oldest';

const sortOptions = {
    all: {},
    name_asc: { sort: 'name', direction: 'asc' },
    name_desc: { sort: 'name', direction: 'desc' },
    newest: { sort: 'created_at', direction: 'desc' },
    oldest: { sort: 'created_at', direction: 'asc' },
} as const;

function readFilters(filters: Filters) {
    const sort = (Object.keys(sortOptions) as ListingSort[]).find((key) => {
        const option = sortOptions[key];
        return 'sort' in option && option.sort === filters.sort && option.direction === filters.direction;
    }) ?? 'all';
    const perPage = Number(filters.per_page ?? 25);

    return {
        search: typeof filters.search === 'string' ? filters.search : '',
        state: typeof filters.state === 'string' ? filters.state : 'all',
        sort,
        idDirection: filters.sort === 'id' && (filters.direction === 'asc' || filters.direction === 'desc')
            ? filters.direction
            : null,
        perPage: Number.isInteger(perPage) && perPage >= 1 && perPage <= 100 ? perPage : 25,
    };
}

type Selection = ReturnType<typeof readFilters>;

export function guestListQuery(selection: Selection, page = 1) {
    return {
        ...(selection.search.trim() ? { search: selection.search.trim() } : {}),
        ...(selection.state !== 'all' ? { state: selection.state } : {}),
        ...(selection.idDirection ? { sort: 'id', direction: selection.idDirection } : sortOptions[selection.sort]),
        ...(selection.perPage === 25 ? {} : { per_page: selection.perPage }),
        ...(page > 1 ? { page } : {}),
    };
}

export function useGuestListQuery(indexUrl: string, filters: Filters) {
    const applied = readFilters(filters);
    const [draft, setDraft] = useState(applied.search);
    const [busy, setBusy] = useState(false);
    const control = useRef({
        draft: applied.search,
        committed: applied,
        target: applied,
        sequence: 0,
        timer: undefined as ReturnType<typeof setTimeout> | undefined,
        active: undefined as { kind: 'search' | 'control'; id?: string; cancel?: () => void } | undefined,
    });

    const cancel = useCallback(() => {
        const current = control.current;
        current.sequence++;
        clearTimeout(current.timer);
        const active = current.active;
        current.active = undefined;
        active?.cancel?.();
    }, []);

    useEffect(() => {
        const pathname = new URL(indexUrl, window.location.origin).pathname;
        const removeNavigation = router.on('navigate', ({ detail }) => {
            if (detail.visitId && detail.visitId === control.current.active?.id) {
                return;
            }

            cancel();
            if (new URL(detail.page.url, window.location.origin).pathname !== pathname) {
                return;
            }

            const selection = readFilters((detail.page.props.filters as Filters | undefined) ?? {});
            control.current.committed = selection;
            control.current.target = selection;
            control.current.draft = selection.search;
            setDraft(selection.search);
            setBusy(false);
        });
        window.addEventListener('popstate', cancel);

        return () => {
            window.removeEventListener('popstate', cancel);
            removeNavigation();
            cancel();
        };
    }, [cancel, indexUrl]);

    function visit(selection: Selection, kind: 'search' | 'control', page = 1, replace = false) {
        cancel();
        const current = control.current;
        const sequence = current.sequence;
        const request: NonNullable<typeof current.active> = { kind };
        let accepted = false;
        const isCurrent = () => current.sequence === sequence;

        router.get(indexUrl, guestListQuery(selection, page), {
            async: true,
            preserveState: true,
            preserveScroll: true,
            replace,
            onStart: (visit) => {
                request.id = visit.id;
                current.active = request;
                setBusy(true);
            },
            onCancelToken: (token) => {
                if (isCurrent()) request.cancel = () => token.cancel();
                else token.cancel();
            },
            onSuccess: (page) => {
                if (!isCurrent()) return;
                current.committed = readFilters((page.props.filters as Filters | undefined) ?? {});
                current.target = current.committed;
                accepted = true;
            },
            onFinish: () => {
                if (!isCurrent()) return;
                current.active = undefined;
                setBusy(false);
                if (accepted) scheduleSearch();
                else current.target = current.committed;
            },
        });
    }

    function scheduleSearch() {
        const current = control.current;
        clearTimeout(current.timer);
        const value = current.draft.trim();
        if (current.active || value === current.committed.search) return;
        current.timer = setTimeout(() => {
            visit({ ...current.committed, search: value }, 'search', 1, true);
        }, 400);
    }

    function updateSearch(value: string) {
        const current = control.current;
        current.draft = value;
        setDraft(value);
        if (!value.trim()) {
            visit({ ...current.target, search: '' }, 'control');
            return;
        }
        if (current.active?.kind === 'search') {
            cancel();
            setBusy(false);
        }
        scheduleSearch();
    }

    function change(patch: Partial<Pick<Selection, 'state' | 'sort' | 'idDirection'>>, page = 1) {
        const current = control.current;
        current.target = { ...current.target, ...patch, search: current.committed.search };
        visit(current.target, 'control', page);
    }

    return {
        applied,
        draft,
        busy,
        updateSearch,
        setState: (state: string) => change({ state }),
        setSort: (sort: string) => {
            if (Object.hasOwn(sortOptions, sort)) change({ sort: sort as ListingSort, idDirection: null });
        },
        setPage: (page: number) => change({}, page),
    };
}
