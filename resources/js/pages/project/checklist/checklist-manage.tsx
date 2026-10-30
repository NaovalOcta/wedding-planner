import { Head, Link, usePage } from '@inertiajs/react';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import ChecklistForm from '@/components/project/checklist/checklist-form';
import ChecklistTable from '@/components/project/checklist/table';
import { SearchBar } from '@/components/search-bar';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { visibleChecklists } from '@/lib/checklist-task';
import { index as taskIndex } from '@/routes/weddings/tasks';
import type { ChecklistItem } from '@/types/project/checklist';
import type {
    ResourceSelection,
    WeddingContext,
} from '@/types/project/checklist-task';

type Props = {
    wedding: WeddingContext;
    checklists: ChecklistItem[];
    permissions: { create: boolean; bulkDelete: boolean };
};
export default function ManageChecklist({
    wedding,
    checklists,
    permissions,
}: Props) {
    const { open } = useDrawerForm();
    const userId = usePage().props.auth.user?.id;
    const [query, setQuery] = useState('');
    const [draftQuery, setDraftQuery] = useState('');
    const [filter, setFilter] = useState('');
    const [sort, setSort] = useState('');
    const [selection, setSelection] = useState<ResourceSelection>({
        resource: 'Checklist',
        ids: [],
    });
    useEffect(() => {
        setSelection({ resource: 'Checklist', ids: [] });
    }, [wedding.id, permissions.bulkDelete, userId]);
    const confirmChange = (change: () => void) => {
        if (
            selection.ids.length &&
            !window.confirm(
                'Mengubah tampilan akan menghapus pilihan saat ini. Lanjutkan?',
            )
        )
            return false;
        setSelection({ resource: 'Checklist', ids: [] });
        change();
        return true;
    };
    const applySearch = () => {
        if (draftQuery === query) return;
        if (!confirmChange(() => setQuery(draftQuery))) setDraftQuery(query);
    };
    const visible = visibleChecklists(
        checklists,
        query,
        filter || 'all',
        sort || 'all',
    );
    return (
        <>
            <Head title="Checklist Management" />
            <div className="m-5 space-y-5 sm:m-10">
                <div className="flex flex-col items-center justify-between gap-5 text-center lg:flex-row lg:text-start">
                    <div>
                        <h1 className="text-3xl font-semibold">
                            Checklist Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola checklist pernikahan {wedding.wedding_name}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Button variant="outline" asChild>
                            <Link href={taskIndex(wedding.id)}>Semua Task</Link>
                        </Button>
                        {permissions.create && (
                            <Button
                                onClick={() =>
                                    open({
                                        appearance: 'ctm',
                                        title: 'Create New Checklist',
                                        render: ({ close, complete }) => (
                                            <ChecklistForm
                                                close={close}
                                                complete={complete}
                                                weddingId={wedding.id}
                                            />
                                        ),
                                    })
                                }
                            >
                                <Plus className="size-4" />
                                Tambah Checklist
                            </Button>
                        )}
                    </div>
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
                            aria-label="Cari Checklist"
                            placeholder="Cari checklist yang anda inginkan..."
                            value={draftQuery}
                            onChange={(e) => {
                                setDraftQuery(e.target.value);
                                if (!selection.ids.length)
                                    setQuery(e.target.value);
                            }}
                            onBlur={applySearch}
                        />
                    </form>
                    <div className="flex w-full flex-col gap-5 sm:flex-row lg:w-auto">
                        <Select
                            value={filter}
                            onValueChange={(value) =>
                                confirmChange(() => setFilter(value))
                            }
                        >
                            <SelectTrigger
                                aria-label="Filter Checklist"
                                className="border-border bg-card text-muted-foreground hover:border-accent hover:text-accent w-full max-w-55 min-w-0 cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0 sm:w-55"
                            >
                                <div className="flex w-full items-center justify-between gap-5">
                                    <SelectValue placeholder="Filter" />
                                    <Filter className="size-4.5" />
                                </div>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All</SelectItem>
                                <SelectItem value="todo">To Do</SelectItem>
                                <SelectItem value="in_progress">
                                    In Progress
                                </SelectItem>
                                <SelectItem value="completed">
                                    Completed
                                </SelectItem>
                                <SelectItem value="cancelled">
                                    Canceled
                                </SelectItem>
                                <SelectItem value="overdue">Overdue</SelectItem>
                                <SelectItem value="high">
                                    High Priority
                                </SelectItem>
                                <SelectItem value="medium">
                                    Medium Priority
                                </SelectItem>
                                <SelectItem value="low">
                                    Low Priority
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Select
                            value={sort}
                            onValueChange={(value) =>
                                confirmChange(() => setSort(value))
                            }
                        >
                            <SelectTrigger
                                aria-label="Urutkan Checklist"
                                className="border-border bg-card text-muted-foreground hover:border-accent hover:text-accent w-full max-w-50 cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0 sm:w-50"
                            >
                                <div className="flex w-full items-center justify-between gap-5">
                                    <SelectValue placeholder="Sort By" />
                                    <ArrowUpDown className="size-4.5" />
                                </div>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All</SelectItem>
                                <SelectItem value="name_asc">
                                    Name (A - Z)
                                </SelectItem>
                                <SelectItem value="name_desc">
                                    Name (Z - A)
                                </SelectItem>
                                <SelectItem value="newest">
                                    Date (Newest)
                                </SelectItem>
                                <SelectItem value="oldest">
                                    Date (Oldest)
                                </SelectItem>
                                <SelectItem value="due_date_asc">
                                    Due Date (Asc)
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
                </div>
                <ChecklistTable
                    checklists={visible}
                    choices={checklists.map(({ id, title }) => ({ id, title }))}
                    weddingId={wedding.id}
                    canBulkDelete={permissions.bulkDelete}
                    selection={selection}
                    setSelection={setSelection}
                />
            </div>
        </>
    );
}
