import {
    createContext,
    useContext,
    useEffect,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import { router } from '@inertiajs/react';
import type { ChecklistRead } from '@/types/project/checklist';
import type { TaskRead } from '@/types/project/task';
import {
    mutationOrigin,
    pageScope,
    type ChecklistTaskPage,
    type ResourceKind,
} from '@/types/project/checklist-context';
import {
    ChildReads,
    queryRecords,
    registerAuthoritativeHistoryTargets,
} from '@/lib/checklist-task';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

type Children = {
    wedding_id: string;
    checklist_id: string;
    tasks: TaskRead[];
    checklist: ChecklistRead;
};
function useChecklistTaskState(page: ChecklistTaskPage) {
    const expectedCycle = usePlanningCycleVersion();
    const [, redraw] = useState(0);
    const [reads] = useState(
        () => new ChildReads<Children>(() => redraw((v) => v + 1)),
    );
    const [expanded, setExpanded] = useState<string[]>(
        page.page_context.kind === 'checklists.show'
            ? [page.page_context.resource_id]
            : [],
    );
    const [selection, setSelection] = useState<{
        kind: ResourceKind | null;
        ids: string[];
    }>({ kind: null, ids: [] });
    const [controls, setControls] = useState({
        query: '',
        filter: 'all',
        sort: 'all',
    });
    const [draftQuery, setDraftQuery] = useState('');
    const [pending, setPending] = useState(false);
    const busy = useRef(false);
    const taskParents = useRef(new Map<string, string>());
    const mounted = useRef(true);
    const latest = useRef(page);
    latest.current = page;
    const [message, setMessage] = useState('');
    const [denied, setDenied] = useState(false);
    const origin = mutationOrigin(page);
    const scope = pageScope(page);
    const parents =
        page.page_context.kind === 'tasks.index' ? [] : page.checklists;
    const checklists = queryRecords(
        (denied ? [] : parents).map(
            (parent) => reads.entries.get(parent.id)?.data?.checklist ?? parent,
        ),
        controls.query,
        controls.filter,
        controls.sort,
        page.business_date,
    );
    const tasks = queryRecords(
        denied ? [] : (page.tasks ?? []),
        controls.query,
        controls.filter,
        controls.sort,
        page.business_date,
    );
    const canSelect = (kind: ResourceKind) =>
        !denied &&
        (kind === 'checklist'
            ? page.permissions.bulkDeleteChecklists
            : page.permissions.bulkDeleteTasks);
    const eligible = (kind: ResourceKind) =>
        kind === 'checklist'
            ? checklists.map((c) => c.id)
            : page.page_context.kind === 'tasks.index'
              ? tasks.map((t) => t.id)
              : checklists.flatMap(
                    (c) =>
                        reads.entries.get(c.id)?.data?.tasks.map((t) => t.id) ??
                        [],
                );
    const confirmReset = () =>
        !selection.ids.length ||
        window.confirm('Pilihan akan dikosongkan. Lanjutkan?');
    function changeControls(change: Partial<typeof controls>) {
        if (busy.current || !confirmReset()) {
            setDraftQuery(controls.query);
            return;
        }
        setSelection({ kind: null, ids: [] });
        setControls((previous) => ({ ...previous, ...change }));
    }
    function search(value: string) {
        setDraftQuery(value);
        if (!selection.ids.length)
            setControls((previous) => ({ ...previous, query: value }));
    }
    function commitSearch() {
        if (draftQuery !== controls.query)
            changeControls({ query: draftQuery });
    }
    function toggle(kind: ResourceKind, id: string) {
        if (busy.current || !canSelect(kind) || !eligible(kind).includes(id))
            return;
        if (selection.kind && selection.kind !== kind && !confirmReset())
            return;
        const current = selection.kind === kind ? selection.ids : [];
        const ids = current.includes(id)
            ? current.filter((value) => value !== id)
            : [...current, id];
        if (ids.length > 100) {
            setMessage('Maksimum 100 item dapat dipilih.');
            return;
        }
        setSelection({ kind, ids });
    }
    function selectAll(kind: ResourceKind, checked: boolean) {
        if (busy.current || !canSelect(kind)) return;
        if (selection.kind && selection.kind !== kind && !confirmReset())
            return;
        const ids = checked ? eligible(kind) : [];
        if (ids.length > 100) {
            setMessage('Maksimum 100 item; pilih secara manual.');
            return;
        }
        setSelection({ kind, ids });
    }
    function begin(): boolean {
        if (busy.current || !mounted.current) return false;
        busy.current = true;
        setPending(true);
        reads.clear();
        setMessage('');
        return true;
    }
    function end() {
        if (!mounted.current) return;
        busy.current = false;
        setPending(false);
    }
    function expected(result: { props: Record<string, unknown> }): boolean {
        const received = result.props as unknown as ChecklistTaskPage;
        return Boolean(
            received.wedding &&
            received.page_context &&
            received.permissions &&
            received.wedding.id === page.wedding.id &&
            pageScope(received) === scope,
        );
    }
    function recover(status: number) {
        busy.current = true;
        reads.clear();
        setDenied(true);
        setSelection({ kind: null, ids: [] });
        window.location.assign(
            status === 404
                ? page.page_context.kind === 'tasks.index'
                    ? page.urls.tasksIndex
                    : page.urls.checklistsIndex
                : page.urls.recovery,
        );
    }
    function remove(kind: ResourceKind, url?: string) {
        if (!canSelect(kind)) return;
        const ids = selection.kind === kind ? selection.ids : [];
        if (!url && !ids.length) return;
        const cascade =
            kind === 'checklist'
                ? ' Seluruh Task yang tersimpan di Checklist ikut dihapus.'
                : '';
        if (
            !window.confirm(
                `Hapus ${url ? '1' : ids.length} ${kind === 'checklist' ? 'Checklist' : 'Task'}?${cascade}`,
            ) ||
            !begin()
        )
            return;
        router.delete(
            url ??
                (kind === 'checklist'
                    ? page.urls.bulkDeleteChecklists
                    : page.urls.bulkDeleteTasks),
            {
                data: url
                    ? { expected_cycle: expectedCycle }
                    : { ids, expected_cycle: expectedCycle },
                headers: { 'X-CTM-Origin': origin },
                preserveScroll: true,
                onSuccess: (result) => {
                    if (expected(result) || kind === 'checklist')
                        setSelection({ kind: null, ids: [] });
                },
                onHttpException: (response: { status: number }) => {
                    if ([401, 403, 404].includes(response.status)) {
                        recover(response.status);
                        return false;
                    }
                    setMessage(
                        'Penghapusan belum dapat dikonfirmasi. Muat ulang sebelum mencoba lagi.',
                    );
                    return false;
                },
                onNetworkError: () => {
                    setMessage(
                        'Koneksi terputus. Periksa data sebelum mencoba hapus lagi.',
                    );
                    return false;
                },
                onError: (errors) =>
                    setMessage(Object.values(errors).join(' ')),
                onFinish: end,
            },
        );
    }
    function load(parent: ChecklistRead) {
        if (
            busy.current ||
            !mounted.current ||
            !latest.current.checklists.some((c) => c.id === parent.id)
        )
            return;
        void reads
            .load(parent.id, async (signal) => {
                const url = new URL(parent.urls.show, window.location.origin);
                if (url.origin !== window.location.origin)
                    throw new Error('Alamat Checklist tidak valid.');
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal,
                    credentials: 'same-origin',
                    redirect: 'error',
                    cache: 'no-store',
                });
                if (!response.ok) {
                    if (
                        [401, 403, 404].includes(response.status) &&
                        !signal.aborted
                    ) {
                        reads.clear();
                        setSelection({ kind: null, ids: [] });
                        recover(response.status);
                    }
                    throw new Error(`Gagal memuat Task (${response.status}).`);
                }
                if (
                    !response.headers
                        .get('content-type')
                        ?.includes('application/json')
                )
                    throw new Error('Respons Task tidak valid.');
                const data: Children = await response.json();
                if (
                    data.wedding_id !== page.wedding.id ||
                    data.checklist_id !== parent.id ||
                    data.checklist?.id !== parent.id ||
                    data.checklist.wedding_id !== page.wedding.id ||
                    !Array.isArray(data.tasks) ||
                    data.tasks.some(
                        (t) =>
                            typeof t.id !== 'string' ||
                            t.wedding_id !== page.wedding.id ||
                            t.checklist_id !== parent.id,
                    )
                )
                    throw new Error('Identitas respons Task tidak cocok.');
                return data;
            })
            .then(() => {
                const data = reads.entries.get(parent.id)?.data;
                if (!data || !mounted.current) return;
                const currentIds = new Set(data.tasks.map((t) => t.id));
                setSelection((previous) =>
                    previous.kind === 'task'
                        ? {
                              ...previous,
                              ids: previous.ids.filter(
                                  (id) =>
                                      taskParents.current.get(id) !==
                                          parent.id || currentIds.has(id),
                              ),
                          }
                        : previous,
                );
                for (const task of data.tasks)
                    taskParents.current.set(task.id, parent.id);
            });
    }
    function toggleExpanded(parent: ChecklistRead) {
        setExpanded((previous) =>
            previous.includes(parent.id)
                ? previous.filter((id) => id !== parent.id)
                : [...previous, parent.id],
        );
        if (!expanded.includes(parent.id)) load(parent);
    }
    useEffect(() => {
        reads.clear();
        setSelection((previous) => ({
            ...previous,
            ids:
                !previous.kind || !canSelect(previous.kind)
                    ? []
                    : previous.ids.filter((id) =>
                          previous.kind === 'checklist'
                              ? parents.some((c) => c.id === id)
                              : page.tasks
                                ? page.tasks.some((t) => t.id === id)
                                : parents.some(
                                      (c) =>
                                          c.id === taskParents.current.get(id),
                                  ),
                      ),
        }));
    }, [page.checklists, page.tasks]);
    useEffect(() => {
        if (!pending)
            for (const parent of parents)
                if (expanded.includes(parent.id)) load(parent);
    }, [expanded, pending, page.checklists, page.tasks]);
    useEffect(() => {
        mounted.current = true;
        registerAuthoritativeHistoryTargets([
            page.urls.checklistsIndex,
            page.urls.tasksIndex,
            ...parents.map((parent) => parent.urls.show),
        ]);
        const refresh = () => {
            if (!begin()) return;
            setMessage('Memuat ulang data...');
            router.reload({
                onSuccess: () => setMessage(''),
                onHttpException: (response) => {
                    if ([401, 403, 404].includes(response.status)) {
                        recover(response.status);
                    } else {
                        setMessage(
                            'Data belum dapat dimuat ulang. Coba lagi setelah koneksi pulih.',
                        );
                    }
                    return false;
                },
                onNetworkError: () => {
                    setMessage(
                        'Koneksi terputus. Data belum dapat diperbarui.',
                    );
                    return false;
                },
                onFinish: end,
            });
        };
        window.addEventListener('focus', refresh);
        return () => {
            mounted.current = false;
            for (const entry of reads.entries.values())
                entry.controller.abort();
            reads.entries.clear();
            window.removeEventListener('focus', refresh);
        };
    }, []);
    return {
        page: denied
            ? {
                  ...page,
                  permissions: {
                      createChecklist: false,
                      createTask: false,
                      bulkDeleteChecklists: false,
                      bulkDeleteTasks: false,
                  },
              }
            : page,
        recover,
        origin,
        scope,
        pending,
        begin,
        end,
        expected,
        message,
        controls,
        changeControls,
        draftQuery,
        search,
        commitSearch,
        checklists,
        tasks,
        selection,
        toggle,
        selectAll,
        eligible,
        remove,
        reads,
        expanded,
        toggleExpanded,
        load,
    };
}
export type ChecklistTaskState = ReturnType<typeof useChecklistTaskState>;
const Context = createContext<ChecklistTaskState | null>(null);
export function ChecklistTaskProvider({
    page,
    children,
}: {
    page: ChecklistTaskPage;
    children: ReactNode;
}) {
    const state = useChecklistTaskState(page);
    return <Context.Provider value={state}>{children}</Context.Provider>;
}
export function useChecklistTasks(): ChecklistTaskState {
    const value = useContext(Context);
    if (!value) throw new Error('Checklist context is missing.');
    return value;
}
