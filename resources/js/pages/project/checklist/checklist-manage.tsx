import {
    ChecklistTaskProvider,
    useChecklistTasks,
} from '@/components/project/checklist/context';
import {
    pageScope,
    type ChecklistTaskPage,
} from '@/types/project/checklist-context';
import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { ChecklistRead } from '@/types/project/checklist';
import ChecklistForm from '../../../components/project/checklist/checklist-form';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import ChecklistTable from '@/components/project/checklist/table';

export default function ManageChecklist(page: ChecklistTaskPage) {
    return (
        <ChecklistTaskProvider key={pageScope(page)} page={page}>
            <ManageChecklistContent />
        </ChecklistTaskProvider>
    );
}
function ManageChecklistContent() {
    const ctm = useChecklistTasks();
    // Used as global state to open drawer for all components
    const { open } = useDrawerForm();

    // Handle Create Form with Drawer
    const handleCreateWithDrawer = (): void => {
        open<ChecklistRead>({
            title: 'Create New Checklist',
            description:
                'Silahkan lengkapi data dibawah untuk membuat checklist baru',
            guarded: true,
            render: (drawer) => (
                <ChecklistForm close={drawer.close} drawer={drawer} ctm={ctm} />
            ),
        });
    };

    return (
        <>
            <Head title="Manage Checklist" />
            <div className="m-5 space-y-5 sm:m-10">
                {/* Header Section */}
                <div className="flex flex-col items-center justify-between gap-5 text-center break-all sm:break-normal lg:flex-row lg:text-start">
                    <div>
                        <h1 className="text-foreground text-3xl font-semibold">
                            Checklist Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola checklist pernikahan dibawah ini
                        </p>
                    </div>
                    {/* Add Checklist */}
                    <Button
                        disabled={
                            !ctm.page.permissions.createChecklist || ctm.pending
                        }
                        onClick={handleCreateWithDrawer}
                        className="hover:text-white"
                    >
                        <div className="flex flex-row items-center">
                            <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
                            <p>Tambah Checklist</p>
                        </div>
                    </Button>
                </div>
                {/** Filter Section */}
                <div className="flex w-full flex-col justify-between gap-5 lg:flex-row">
                    {/* Search Bar */}
                    <SearchBar
                        className="text-base"
                        value={ctm.draftQuery}
                        onChange={(event) => ctm.search(event.target.value)}
                        onBlur={ctm.commitSearch}
                        onKeyDown={(event) => {
                            if (
                                event.key === 'Enter' &&
                                !event.nativeEvent.isComposing
                            )
                                ctm.commitSearch();
                        }}
                        id="search_bar"
                        name="search_bar"
                        placeholder="Cari checklist yang anda inginkan..."
                    />
                    <div className="flex w-auto flex-col items-start gap-5 sm:flex-row sm:items-center">
                        {/* Filter */}
                        <div className="flex w-full max-w-55 min-w-0 items-start gap-2 sm:min-w-55">
                            <Select
                                name="filter_status"
                                value={ctm.controls.filter}
                                onValueChange={(filter) =>
                                    ctm.changeControls({ filter })
                                }
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex w-full items-center justify-between gap-5">
                                        <SelectValue placeholder="Filter" />
                                        <Filter className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    <SelectItem
                                        value="todo"
                                        className="cursor-pointer"
                                    >
                                        To Do
                                    </SelectItem>
                                    <SelectItem
                                        value="in progress"
                                        className="cursor-pointer"
                                    >
                                        In Progress
                                    </SelectItem>
                                    <SelectItem
                                        value="completed"
                                        className="cursor-pointer"
                                    >
                                        Completed
                                    </SelectItem>
                                    <SelectItem
                                        value="canceled"
                                        className="cursor-pointer"
                                    >
                                        Canceled
                                    </SelectItem>
                                    <SelectItem
                                        value="overdue"
                                        className="cursor-pointer"
                                    >
                                        Overdue
                                    </SelectItem>
                                    <SelectItem
                                        value="high"
                                        className="cursor-pointer"
                                    >
                                        High Priority
                                    </SelectItem>
                                    <SelectItem
                                        value="medium"
                                        className="cursor-pointer"
                                    >
                                        Medium Priority
                                    </SelectItem>
                                    <SelectItem
                                        value="low"
                                        className="cursor-pointer"
                                    >
                                        Low Priority
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        {/* Sorting */}
                        <div className="flex w-full max-w-50 min-w-0 items-center gap-2 sm:min-w-50">
                            <Select
                                name="sorting_status"
                                value={ctm.controls.sort}
                                onValueChange={(sort) =>
                                    ctm.changeControls({ sort })
                                }
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex items-center justify-between gap-5">
                                        <SelectValue placeholder="Sort By" />
                                        <ArrowUpDown className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    <SelectItem
                                        value="name_asc"
                                        className="cursor-pointer"
                                    >
                                        Name (A - Z)
                                    </SelectItem>
                                    <SelectItem
                                        value="name_desc"
                                        className="cursor-pointer"
                                    >
                                        Name (Z - A)
                                    </SelectItem>
                                    <SelectItem
                                        value="newest"
                                        className="cursor-pointer"
                                    >
                                        Date (Newest)
                                    </SelectItem>
                                    <SelectItem
                                        value="oldest"
                                        className="cursor-pointer"
                                    >
                                        Date (Oldest)
                                    </SelectItem>
                                    <SelectItem
                                        value="due_date_asc"
                                        className="cursor-pointer"
                                    >
                                        Due Date (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="due_date_desc"
                                        className="cursor-pointer"
                                    >
                                        Due Date (Desc)
                                    </SelectItem>
                                    <SelectItem
                                        value="priority_asc"
                                        className="cursor-pointer"
                                    >
                                        Priority (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="priority_desc"
                                        className="cursor-pointer"
                                    >
                                        Priority (Desc)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>
                <p role="status" aria-live="polite">
                    {ctm.message}
                </p>
                {/* Main Content Section */}
                <ChecklistTable checklists={ctm.checklists} />
                <p className="text-muted-foreground text-sm" role="status">
                    Menampilkan {ctm.checklists.length} checklist
                </p>
            </div>
        </>
    );
}

// ManageChecklist.layout = {
//   breadcrumbs: [
//     {
//       title: 'Manage Invited Project',
//       href: member_invited_projects(),
//     },
//   ],
// };
