import { Link, router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronRight,
    ChevronsUp,
    ChevronUp,
    CirclePlus,
    Pencil,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import ChecklistForm from './checklist-form';
import DeleteButton from './delete-button';
import TaskForm from './task/task-form';
import { Button } from '@/components/ui/button';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import {
    checklistProgress,
    dateOnly,
    jakartaTimestampDate,
} from '@/lib/checklist-task';
import { destroy, index, show } from '@/routes/weddings/checklists';
import {
    destroy as destroyTask,
    show as showTask,
} from '@/routes/weddings/tasks';
import type { ChecklistItem } from '@/types/project/checklist';
import type {
    ChecklistChoice,
    ResourceSelection,
    TaskItem,
} from '@/types/project/checklist-task';

type Props = {
    checklists: ChecklistItem[];
    choices: ChecklistChoice[];
    weddingId: number;
    canSelect: boolean;
    selection: ResourceSelection;
    toggleSelect: (resource: ResourceSelection['resource'], id: number) => void;
    onTasksAvailable: (ids: number[]) => void;
    refreshRevision: number;
};
type ChildState = { state: 'loading' | 'error' | 'ready'; tasks: TaskItem[] };
type Envelope = { wedding_id: number; checklist_id: number; tasks: TaskItem[] };

const statusClass = {
    todo: 'bg-card-tag-todo',
    in_progress: 'bg-card-tag-in-progress',
    completed: 'bg-card-tag-completed',
    cancelled: 'bg-card-tag-canceled',
};
function Status({ value }: { value: keyof typeof statusClass }) {
    return (
        <div
            className={`flex justify-center rounded-sm py-0.5 text-white capitalize ${statusClass[value]}`}
        >
            {value === 'cancelled' ? 'canceled' : value.replace('_', ' ')}
        </div>
    );
}
function Priority({ value }: { value: TaskItem['priority'] | null }) {
    if (!value) return <span>━</span>;
    const Icon =
        value === 'high'
            ? ChevronsUp
            : value === 'medium'
              ? ChevronUp
              : ChevronDown;
    return (
        <span className="flex items-center gap-2 capitalize">
            <Icon
                className={`size-4 ${value === 'high' ? 'text-red-500' : value === 'medium' ? 'text-orange-400' : 'text-blue-400'}`}
            />
            {value}
        </span>
    );
}
function DateCell({
    value,
    timestamp = false,
}: {
    value: string | null;
    timestamp?: boolean;
}) {
    return value ? (
        <span className="flex items-center gap-2">
            <CalendarDays className="size-4" />
            {timestamp ? jakartaTimestampDate(value) : dateOnly(value)}
        </span>
    ) : (
        <span>━</span>
    );
}

export default function TableContent({
    checklists,
    choices,
    weddingId,
    canSelect,
    selection,
    toggleSelect,
    onTasksAvailable,
    refreshRevision,
}: Props) {
    const { open } = useDrawerForm();
    const userId = usePage().props.auth.user?.id;
    const [expanded, setExpanded] = useState<number[]>([]);
    const [children, setChildren] = useState<Record<number, ChildState>>({});
    const generations = useRef<Record<number, number>>({});
    const requestSequence = useRef(0);
    const mounted = useRef(true);
    const revision = useRef(refreshRevision);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useEffect(() => {
        setExpanded([]);
        setChildren({});
        generations.current = {};
        requestSequence.current += 1;
    }, [weddingId, canSelect, userId]);
    useEffect(() => {
        onTasksAvailable([
            ...new Set(
                Object.values(children).flatMap((child) =>
                    child.state === 'ready'
                        ? child.tasks
                              .filter((task) => task.permissions?.delete)
                              .map((task) => task.id)
                        : [],
                ),
            ),
        ]);
    }, [children, onTasksAvailable]);
    const load = (id: number) => {
        const generation = ++requestSequence.current;
        generations.current[id] = generation;
        setChildren((previous) => ({
            ...previous,
            [id]: { state: 'loading', tasks: [] },
        }));
        let received = false;
        router.visit(index.url(weddingId), {
            data: { checklist_id: id },
            only: ['checklistChildren'],
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            async: true,
            onSuccess: (page) => {
                const result = page.props.checklistChildren as
                    | Envelope
                    | undefined;
                if (!mounted.current || generations.current[id] !== generation)
                    return;
                if (
                    page.component === 'checklists/index' &&
                    result?.wedding_id === weddingId &&
                    result.checklist_id === id &&
                    Array.isArray(result.tasks)
                ) {
                    received = true;
                    setChildren((previous) => ({
                        ...previous,
                        [id]: { state: 'ready', tasks: result.tasks },
                    }));
                }
            },
            onFinish: () => {
                if (
                    !received &&
                    mounted.current &&
                    generations.current[id] === generation
                )
                    setChildren((previous) => ({
                        ...previous,
                        [id]: { state: 'error', tasks: [] },
                    }));
            },
            onHttpException: () => false,
            onNetworkError: () => false,
        });
    };
    const toggle = (id: number) => {
        if (expanded.includes(id)) {
            generations.current[id] = ++requestSequence.current;
            setExpanded((current) => current.filter((value) => value !== id));
        } else {
            setExpanded((current) => [...current, id]);
            load(id);
        }
    };
    const refreshChildren = () => expanded.forEach(load);
    useEffect(() => {
        if (revision.current !== refreshRevision) {
            revision.current = refreshRevision;
            refreshChildren();
        }
    });
    if (!checklists.length)
        return (
            <tr>
                <td
                    colSpan={8}
                    className="text-muted-foreground px-5 py-8 text-center"
                >
                    Tidak ada data checklist.
                </td>
            </tr>
        );
    return checklists.map((checklist) => {
        const isExpanded = expanded.includes(checklist.id);
        const child = children[checklist.id];
        return (
            <Fragment key={checklist.id}>
                <tr
                    className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors ${isExpanded ? 'bg-muted/20' : ''}`}
                >
                    <td className="w-15 px-5 py-3.5">
                        {canSelect && isExpanded && (
                            <input
                                type="checkbox"
                                className="accent-primary h-4 w-4"
                                aria-label={`Pilih Checklist ${checklist.title}`}
                                disabled={!checklist.permissions?.delete}
                                checked={
                                    selection.resource === 'Checklist' &&
                                    selection.ids.includes(checklist.id)
                                }
                                onChange={() =>
                                    toggleSelect('Checklist', checklist.id)
                                }
                            />
                        )}
                    </td>
                    <td className="group max-w-45 px-5 py-4 font-semibold whitespace-nowrap">
                        <div className="flex items-center justify-between gap-5">
                            <div className="flex items-center gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`${isExpanded ? 'Tutup' : 'Buka'} daftar Task ${checklist.title}`}
                                    aria-expanded={isExpanded}
                                    onClick={() => toggle(checklist.id)}
                                >
                                    <ChevronRight
                                        className={`size-4 transition-transform ${isExpanded ? 'rotate-90' : ''}`}
                                    />
                                </Button>
                                <Link
                                    href={show({
                                        wedding: weddingId,
                                        checklist: checklist.id,
                                    })}
                                    className="hover:text-accent"
                                    title={checklist.title}
                                >
                                    <span className="block max-w-60 truncate">
                                        {checklist.title}
                                    </span>
                                    <span className="text-muted-foreground block text-sm font-normal">
                                        {checklistProgress(
                                            checklist.completed_tasks_count,
                                            checklist.tasks_count,
                                        )}
                                    </span>
                                </Link>
                            </div>
                            <div className="flex gap-2 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 max-md:opacity-100">
                                {checklist.permissions?.update && (
                                    <>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            title="Tambahkan Task"
                                            aria-label={`Tambahkan Task ke ${checklist.title}`}
                                            onClick={() =>
                                                open({
                                                    appearance: 'ctm',
                                                    title: 'Create New Task',
                                                    render: ({
                                                        close,
                                                        complete,
                                                    }) => (
                                                        <TaskForm
                                                            close={close}
                                                            complete={complete}
                                                            weddingId={
                                                                weddingId
                                                            }
                                                            checklistId={
                                                                checklist.id
                                                            }
                                                            checklists={choices}
                                                            onSaved={
                                                                refreshChildren
                                                            }
                                                        />
                                                    ),
                                                })
                                            }
                                        >
                                            <CirclePlus className="size-4" />
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            title="Edit Checklist"
                                            aria-label={`Edit Checklist ${checklist.title}`}
                                            onClick={() =>
                                                open({
                                                    appearance: 'ctm',
                                                    title: checklist.title,
                                                    description:
                                                        checklist.description,
                                                    render: ({
                                                        close,
                                                        complete,
                                                    }) => (
                                                        <ChecklistForm
                                                            close={close}
                                                            complete={complete}
                                                            weddingId={
                                                                weddingId
                                                            }
                                                            checklist={
                                                                checklist
                                                            }
                                                        />
                                                    ),
                                                })
                                            }
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                    </>
                                )}
                                {checklist.permissions?.delete && (
                                    <DeleteButton
                                        action={destroy({
                                            wedding: weddingId,
                                            checklist: checklist.id,
                                        })}
                                        label={`Hapus Checklist ${checklist.title}`}
                                        confirmation={`Hapus Checklist “${checklist.title}” beserta seluruh Task yang terkait?`}
                                    />
                                )}
                            </div>
                        </div>
                    </td>
                    <td
                        title={checklist.description}
                        className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                    >
                        {checklist.description || '━'}
                    </td>
                    <td className="px-5 py-4">
                        <Status value={checklist.summary.status} />
                    </td>
                    <td className="px-5 py-4">
                        <Priority value={checklist.summary.active_priority} />
                    </td>
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <DateCell value={checklist.created_at} timestamp />
                    </td>
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <DateCell value={checklist.summary.active_due_date} />
                    </td>
                    <td className="text-muted-foreground px-5 py-4">━</td>
                </tr>
                {isExpanded && (!child || child.state === 'loading') && (
                    <tr>
                        <td
                            colSpan={8}
                            className="text-muted-foreground px-5 py-4 text-center"
                        >
                            Memuat Task...
                        </td>
                    </tr>
                )}
                {isExpanded && child?.state === 'error' && (
                    <tr>
                        <td
                            colSpan={8}
                            className="text-muted-foreground px-5 py-4 text-center"
                        >
                            Task tidak dapat dimuat.{' '}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => load(checklist.id)}
                            >
                                Coba lagi
                            </Button>
                        </td>
                    </tr>
                )}
                {isExpanded &&
                    child?.state === 'ready' &&
                    child.tasks.length === 0 && (
                        <tr>
                            <td
                                colSpan={8}
                                className="text-muted-foreground px-5 py-8 text-center"
                            >
                                Belum ada task pada checklist ini.
                            </td>
                        </tr>
                    )}
                {isExpanded &&
                    child?.state === 'ready' &&
                    child.tasks.map((task) => (
                        <tr
                            key={task.id}
                            className="divide-border border-primary/40 divide-x border-l-2 bg-stone-200/60 text-xs"
                        >
                            <td className="w-15 px-5 py-3.5">
                                {canSelect && (
                                    <input
                                        type="checkbox"
                                        className="accent-primary h-4 w-4"
                                        aria-label={`Pilih Task ${task.title}`}
                                        disabled={!task.permissions?.delete}
                                        checked={
                                            selection.resource === 'Task' &&
                                            selection.ids.includes(task.id)
                                        }
                                        onChange={() =>
                                            toggleSelect('Task', task.id)
                                        }
                                    />
                                )}
                            </td>
                            <td
                                title={task.title}
                                className="group max-w-45 px-5 py-4 pl-15 font-semibold whitespace-nowrap"
                            >
                                <div className="flex items-center justify-between gap-5">
                                    <Link
                                        href={showTask({
                                            wedding: weddingId,
                                            task: task.id,
                                        })}
                                        className="hover:text-accent truncate"
                                    >
                                        {task.title}
                                    </Link>
                                    <div className="flex gap-2 opacity-0 group-focus-within:opacity-100 group-hover:opacity-100 max-md:opacity-100">
                                        {task.permissions?.update && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Edit Task ${task.title}`}
                                                onClick={() =>
                                                    open({
                                                        appearance: 'ctm',
                                                        title: task.title,
                                                        description:
                                                            task.description ??
                                                            '━',
                                                        render: ({
                                                            close,
                                                            complete,
                                                        }) => (
                                                            <TaskForm
                                                                close={close}
                                                                complete={
                                                                    complete
                                                                }
                                                                weddingId={
                                                                    weddingId
                                                                }
                                                                checklists={
                                                                    choices
                                                                }
                                                                task={task}
                                                                onSaved={
                                                                    refreshChildren
                                                                }
                                                            />
                                                        ),
                                                    })
                                                }
                                            >
                                                <Pencil className="size-4" />
                                            </Button>
                                        )}
                                        {task.permissions?.delete && (
                                            <DeleteButton
                                                action={destroyTask({
                                                    wedding: weddingId,
                                                    task: task.id,
                                                })}
                                                label={`Hapus Task ${task.title}`}
                                                confirmation={`Hapus Task “${task.title}”?`}
                                                onDeleted={refreshChildren}
                                            />
                                        )}
                                    </div>
                                </div>
                            </td>
                            <td
                                title={task.description ?? ''}
                                className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap"
                            >
                                {task.description || '━'}
                            </td>
                            <td className="px-5 py-4">
                                <Status value={task.status} />
                            </td>
                            <td className="px-5 py-4">
                                <Priority value={task.priority} />
                            </td>
                            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                <DateCell value={task.created_at} timestamp />
                            </td>
                            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                <DateCell value={task.due_date} />
                            </td>
                            <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                                <DateCell value={task.completed_at} timestamp />
                            </td>
                        </tr>
                    ))}
            </Fragment>
        );
    });
}
