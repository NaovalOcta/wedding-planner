import { Head, Link } from '@inertiajs/react';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import TaskTable from '@/components/project/checklist/task/table';
import TaskForm from '@/components/project/checklist/task/task-form';
import { SearchBar } from '@/components/search-bar';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { jakartaDate, visibleTasks } from '@/lib/checklist-task';
import { index as checklistIndex } from '@/routes/weddings/checklists';
import { taskStatusEnum } from '@/types/project/checklist-task';
import type {
    ChecklistChoice,
    TaskItem,
    WeddingContext,
} from '@/types/project/checklist-task';

type Props = {
    wedding: WeddingContext;
    tasks: TaskItem[];
    checklists: ChecklistChoice[];
    permissions: { create: boolean; bulkDelete: boolean };
    checklistId?: number;
};
export default function ManageTask({
    wedding,
    tasks,
    checklists,
    permissions,
    checklistId,
}: Props) {
    const { open } = useDrawerForm();
    const [query, setQuery] = useState('');
    const [draftQuery, setDraftQuery] = useState('');
    const [filter, setFilter] = useState('');
    const [sort, setSort] = useState('');
    const [selection, setSelection] = useState<number[]>([]);
    useEffect(() => {
        setSelection([]);
    }, [wedding.id, checklistId, permissions.bulkDelete]);
    const confirmChange = (change: () => void) => {
        if (
            selection.length &&
            !window.confirm(
                'Mengubah tampilan akan menghapus pilihan saat ini. Lanjutkan?',
            )
        )
            return false;
        setSelection([]);
        change();
        return true;
    };
    const applySearch = () => {
        if (draftQuery !== query && !confirmChange(() => setQuery(draftQuery)))
            setDraftQuery(query);
    };
    const visible = visibleTasks(
        tasks,
        query,
        filter || 'all',
        sort || 'all',
        jakartaDate(new Date()),
    );
    return (
        <>
            <Head title="Task Management" />
            <div className="m-5 space-y-5 sm:m-10">
                <Link
                    href={checklistIndex(wedding.id)}
                    className="text-muted-foreground hover:text-accent"
                >
                    ← Checklist Management
                </Link>
                <div className="flex flex-col items-center justify-between gap-5 text-center lg:flex-row lg:text-start">
                    <div>
                        <h1 className="text-3xl font-semibold">
                            Task Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola Task pernikahan {wedding.wedding_name}
                        </p>
                    </div>
                    {permissions.create && (
                        <Button
                            onClick={() =>
                                open({
                                    appearance: 'ctm',
                                    title: 'Create New Task',
                                    render: ({ close, complete }) => (
                                        <TaskForm
                                            close={close}
                                            complete={complete}
                                            weddingId={wedding.id}
                                            checklists={checklists}
                                            checklistId={checklistId}
                                        />
                                    ),
                                })
                            }
                        >
                            <Plus className="size-4" />
                            Tambah Task
                        </Button>
                    )}
                </div>
                <div className="flex flex-col justify-between gap-5 lg:flex-row">
                    <form
                        className="w-full"
                        onSubmit={(event) => {
                            event.preventDefault();
                            applySearch();
                        }}
                    >
                        <SearchBar
                            aria-label="Cari Task"
                            placeholder="Cari Task yang anda inginkan..."
                            value={draftQuery}
                            onChange={(e) => {
                                setDraftQuery(e.target.value);
                                if (!selection.length) setQuery(e.target.value);
                            }}
                            onBlur={applySearch}
                        />
                    </form>
                    <Select
                        value={filter}
                        onValueChange={(value) =>
                            confirmChange(() => setFilter(value))
                        }
                    >
                        <SelectTrigger
                            aria-label="Filter Task"
                            className="border-border bg-card text-muted-foreground hover:border-accent hover:text-accent w-full max-w-55 cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0 lg:w-55"
                        >
                            <div className="flex w-full items-center justify-between gap-5">
                                <SelectValue placeholder="Filter" />
                                <Filter className="size-4.5" />
                            </div>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All</SelectItem>
                            {taskStatusEnum.map((status) => (
                                <SelectItem key={status} value={status}>
                                    {status.replace('_', ' ')}
                                </SelectItem>
                            ))}
                            <SelectItem value="overdue">Overdue</SelectItem>
                            {['low', 'medium', 'high'].map((priority) => (
                                <SelectItem key={priority} value={priority}>
                                    {priority} priority
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={sort}
                        onValueChange={(value) =>
                            confirmChange(() => setSort(value))
                        }
                    >
                        <SelectTrigger
                            aria-label="Urutkan Task"
                            className="border-border bg-card text-muted-foreground hover:border-accent hover:text-accent w-full max-w-50 cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0 lg:w-50"
                        >
                            <div className="flex w-full items-center justify-between gap-5">
                                <SelectValue placeholder="Sort By" />
                                <ArrowUpDown className="size-4.5" />
                            </div>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All</SelectItem>
                            <SelectItem value="newest">
                                Tanggal (Terbaru)
                            </SelectItem>
                            <SelectItem value="oldest">
                                Tanggal (Terlama)
                            </SelectItem>
                            <SelectItem value="name_asc">
                                Nama (A - Z)
                            </SelectItem>
                            <SelectItem value="name_desc">
                                Name (Z - A)
                            </SelectItem>
                            <SelectItem value="due_date_asc">
                                Tenggat (Terdekat)
                            </SelectItem>
                            <SelectItem value="due_date_desc">
                                Due Date (Desc)
                            </SelectItem>
                            <SelectItem value="priority_asc">
                                Priority (Asc)
                            </SelectItem>
                            <SelectItem value="priority_desc">
                                Priority (Desc)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <TaskTable
                    tasks={visible}
                    checklists={checklists}
                    weddingId={wedding.id}
                    canBulkDelete={permissions.bulkDelete}
                    selection={selection}
                    setSelection={setSelection}
                />
            </div>
        </>
    );
}
