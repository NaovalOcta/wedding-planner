import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import ChecklistForm from '@/components/project/checklist/checklist-form';
import ChecklistTable from '@/components/project/checklist/table';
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
import { index as taskIndex } from '@/routes/weddings/tasks';
import type { ChecklistItem } from '@/types/project/checklist';
import type { WeddingContext } from '@/types/project/checklist-task';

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
    const [query, setQuery] = useState('');
    const [sort, setSort] = useState('newest');
    const visible = checklists
        .filter((c) =>
            `${c.title} ${c.description}`
                .toLocaleLowerCase('id-ID')
                .includes(query.toLocaleLowerCase('id-ID')),
        )
        .toSorted((a, b) => {
            if (sort === 'name_asc') {
                return a.title.localeCompare(b.title);
            }
            if (sort === 'name_desc') {
                return b.title.localeCompare(a.title);
            }
            return sort === 'oldest'
                ? a.created_at.localeCompare(b.created_at)
                : b.created_at.localeCompare(a.created_at);
        });
    return (
        <>
            <Head title="Checklist Management" />
            <div className="m-5 space-y-5 sm:m-10">
                <div className="flex flex-col items-start justify-between gap-5 lg:flex-row lg:items-center">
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
                                        title: 'Create New Checklist',
                                        render: ({ close }) => (
                                            <ChecklistForm
                                                close={close}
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
                    <SearchBar
                        aria-label="Cari Checklist"
                        placeholder="Cari checklist yang anda inginkan..."
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                    <Select value={sort} onValueChange={setSort}>
                        <SelectTrigger
                            aria-label="Urutkan Checklist"
                            className="w-full lg:w-60"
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
                            <SelectItem value="name_desc">
                                Nama (Z - A)
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <ChecklistTable
                    checklists={visible}
                    weddingId={wedding.id}
                    canBulkDelete={permissions.bulkDelete}
                />
            </div>
        </>
    );
}
