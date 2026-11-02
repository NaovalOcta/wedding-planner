import type { TaskRead } from '@/types/project/task';
import TaskTableContent from './table-content';
import { Input } from '@/components/ui/input';
import { useChecklistTasks } from '../context';
import { Button } from '@/components/ui/button';

export default function TaskTable({ tasks }: { tasks: TaskRead[] }) {
    const ctm = useChecklistTasks();
    const selectedIds = ctm.selection.kind === 'task' ? ctm.selection.ids : [];
    const allTaskIds = tasks.map((t) => t.id);
    const allChecked =
        allTaskIds.length > 0 &&
        allTaskIds.every((id) => selectedIds.includes(id));
    const toggleSelect = (id: string) => ctm.toggle('task', id);
    const handleSelectAll = (checked: boolean) =>
        ctm.selectAll('task', checked);
    const handleBulkDelete = () => ctm.remove('task');
    return (
        <>
            {/* Toolbar */}
            <div
                className={`fixed inset-x-0 -bottom-2 z-50 flex justify-center transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}
            >
                {/* Selected Item Delete Button (Bulk Delete Button) */}
                <div
                    className={`bg-primary border-border flex w-auto items-center justify-center gap-3 rounded-md border-2 p-2 ${selectedIds.length > 0 ? '' : 'invisible'}`}
                >
                    {/* Delete Task - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={ctm.pending}
                        onClick={handleBulkDelete}
                    >
                        <div>
                            <i className="fa-solid fa-trash mr-2"></i>
                            Delete {selectedIds.length} item
                        </div>
                    </Button>
                    {/* Select All Task - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => handleSelectAll(!allChecked)}
                    >
                        {allChecked ? (
                            <div>
                                <i className="fa-solid fa-square mr-2"></i>
                                Deselect All
                            </div>
                        ) : (
                            <div>
                                <i className="fa-solid fa-square-check mr-2"></i>
                                Select All
                            </div>
                        )}
                    </Button>
                </div>
            </div>
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    {/* Main Table */}
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        {/* Header Tabel */}
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                <th className="w-15 px-5 py-3.5 font-semibold">
                                    <Input
                                        type="checkbox"
                                        aria-label="Pilih item"
                                        className="accent-primary h-4 max-w-4 cursor-pointer"
                                        disabled={
                                            !ctm.page.permissions
                                                .bulkDeleteTasks || ctm.pending
                                        }
                                        checked={allChecked}
                                        onChange={(e) =>
                                            handleSelectAll(e.target.checked)
                                        }
                                    />
                                </th>

                                {/* Bungkus teks dengan <div> yang memiliki resize-x */}
                                <th className="p-0 font-semibold">
                                    <div className="w-80 min-w-80 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Title
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Description
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-35 min-w-35 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Status
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-30 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Priority
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Created Date
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Due Date
                                    </div>
                                </th>

                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Completed Date
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-border divide-x divide-y">
                            <TaskTableContent
                                tasks={tasks}
                                selectedIds={selectedIds}
                                toggleSelect={toggleSelect}
                            />
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
