import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import TaskTable from '@/components/project/checklist/task/table';
import TaskForm from '@/components/project/checklist/task/task-form';
import { SearchBar } from '@/components/search-bar';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useDrawerForm } from '@/hooks/use-drawer-form';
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
    const [filter, setFilter] = useState('all');
    const [sort, setSort] = useState('newest');
    const visible = tasks
        .filter(
            (task) =>
                `${task.title} ${task.description ?? ''}`
                    .toLocaleLowerCase('id-ID')
                    .includes(query.toLocaleLowerCase('id-ID')) &&
                (filter === 'all' ||
                    task.status === filter ||
                    task.priority === filter),
        )
        .toSorted((a, b) => {
            if (sort === 'name_asc') {
                return a.title.localeCompare(b.title);
            }
            if (sort === 'due_date_asc') {
                return (a.due_date ?? '9999').localeCompare(
                    b.due_date ?? '9999',
                );
            }
            return sort === 'oldest'
                ? a.created_at.localeCompare(b.created_at)
                : b.created_at.localeCompare(a.created_at);
        });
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
                <div className="flex flex-col items-start justify-between gap-5 lg:flex-row lg:items-center">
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
                                    title: 'Create New Task',
                                    render: ({ close }) => (
                                        <TaskForm
                                            close={close}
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
                    <SearchBar
                        aria-label="Cari Task"
                        placeholder="Cari Task yang anda inginkan..."
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                    <Select value={filter} onValueChange={setFilter}>
                        <SelectTrigger
                            aria-label="Filter Task"
                            className="w-full lg:w-52"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Semua status / prioritas
                            </SelectItem>
                            {taskStatusEnum.map((status) => (
                                <SelectItem key={status} value={status}>
                                    {status.replace('_', ' ')}
                                </SelectItem>
                            ))}
                            {['low', 'medium', 'high'].map((priority) => (
                                <SelectItem key={priority} value={priority}>
                                    {priority} priority
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={sort} onValueChange={setSort}>
                        <SelectTrigger
                            aria-label="Urutkan Task"
                            className="w-full lg:w-52"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="newest">
                                Tanggal (Terbaru)
                            </SelectItem>
                            <SelectItem value="oldest">
                                Tanggal (Terlama)
                            </SelectItem>
                            <SelectItem value="name_asc">
                                Nama (A - Z)
                            </SelectItem>
                            <SelectItem value="due_date_asc">
                                Tenggat (Terdekat)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <TaskTable
                    tasks={visible}
                    checklists={checklists}
                    weddingId={wedding.id}
                    canBulkDelete={permissions.bulkDelete}
                />
            </div>
        </>
    );
}
