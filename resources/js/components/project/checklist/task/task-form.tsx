import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import { jakartaDate, taskOrigin } from '@/lib/checklist-task';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { store, update } from '@/routes/weddings/tasks';
import { taskStatusEnum } from '@/types/project/checklist-task';
import type { ChecklistChoice, TaskItem } from '@/types/project/checklist-task';

type Props = {
    close: () => void;
    complete?: () => void;
    weddingId: number;
    checklists: ChecklistChoice[];
    task?: TaskItem;
    checklistId?: number;
    onSaved?: () => void;
};
export default function TaskForm({
    close,
    complete = close,
    weddingId,
    checklists,
    task,
    checklistId,
    onSaved,
}: Props) {
    const page = usePage<{ checklist?: { id: number } }>();
    const origin = taskOrigin(page.component, page.props.checklist?.id);
    const { registerGuard } = useDrawerForm();
    const [initialBusinessDate] = useState(() => jakartaDate(new Date()));
    const form = useForm({
        title: task?.title ?? '',
        description: task?.description ?? '',
        due_date: task
            ? (task.due_date?.slice(0, 10) ?? '')
            : initialBusinessDate,
        status: task?.status ?? 'todo',
        priority: task?.priority ?? 'low',
        checklist_id:
            task?.checklist_id?.toString() ?? checklistId?.toString() ?? '',
    });
    const guard = useRef({ dirty: false, pending: false });
    guard.current = { dirty: form.isDirty, pending: form.processing };
    useEffect(() => registerGuard(() => guard.current), [registerGuard]);
    return (
        <form
            className="space-y-4 p-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (form.processing) {
                    return;
                }
                guard.current.pending = true;
                form.transform((data) => ({
                    ...data,
                    description: data.description || null,
                    checklist_id: data.checklist_id
                        ? Number(data.checklist_id)
                        : null,
                }));
                form.submit(
                    task
                        ? update({ wedding: weddingId, task: task.id })
                        : store(weddingId),
                    {
                        preserveScroll: true,
                        headers: origin ? { 'X-CTM-Origin': origin } : {},
                        onSuccess: () => {
                            toast.success('Task berhasil disimpan.');
                            complete();
                            onSaved?.();
                        },
                        onError: () =>
                            toast.error(
                                'Task belum tersimpan. Periksa formulir.',
                            ),
                        onFinish: () => {
                            guard.current.pending = false;
                        },
                    },
                );
            }}
        >
            <div>
                <label
                    htmlFor="task-title"
                    className="mb-1 block text-sm font-medium"
                >
                    Title <span className="text-red-500">*</span>
                </label>
                <Input
                    id="task-title"
                    className="h-11 rounded-lg"
                    name="title"
                    required
                    maxLength={255}
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    placeholder="Masukkan judul task"
                    aria-invalid={!!form.errors.title}
                />
                <InputError message={form.errors.title} />
            </div>
            <div>
                <label
                    htmlFor="task-description"
                    className="mb-1 block text-sm font-medium"
                >
                    Description
                </label>
                <Input
                    id="task-description"
                    className="h-11 rounded-lg"
                    name="description"
                    value={form.data.description}
                    onChange={(e) =>
                        form.setData('description', e.target.value)
                    }
                    placeholder="Masukkan deskripsi singkat untuk checklist"
                />
                <InputError message={form.errors.description} />
            </div>
            <div>
                <label
                    htmlFor="task-status"
                    className="mb-1 block text-sm font-medium"
                >
                    Status <span className="text-red-500">*</span>
                </label>
                <Select
                    name="status"
                    required
                    value={form.data.status}
                    onValueChange={(value) =>
                        form.setData('status', value as TaskItem['status'])
                    }
                >
                    <SelectTrigger
                        id="task-status"
                        className="h-11 w-full rounded-lg"
                    >
                        <SelectValue placeholder="Pilih status" />
                    </SelectTrigger>
                    <SelectContent>
                        {taskStatusEnum.map((status) => (
                            <SelectItem key={status} value={status}>
                                {status.replace('_', ' ')}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.status} />
            </div>
            <div>
                <label
                    htmlFor="task-priority"
                    className="mb-1 block text-sm font-medium"
                >
                    Priority <span className="text-red-500">*</span>
                </label>
                <Select
                    name="priority"
                    required
                    value={form.data.priority}
                    onValueChange={(value) =>
                        form.setData('priority', value as TaskItem['priority'])
                    }
                >
                    <SelectTrigger
                        id="task-priority"
                        className="h-11 w-full rounded-lg"
                    >
                        <SelectValue placeholder="Pilih prioritas" />
                    </SelectTrigger>
                    <SelectContent>
                        {['low', 'medium', 'high'].map((priority) => (
                            <SelectItem key={priority} value={priority}>
                                {priority}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.priority} />
            </div>
            <div>
                <label
                    htmlFor="task-due-date"
                    className="mb-1 block text-sm font-medium"
                >
                    Due date <span className="text-red-500">*</span>
                </label>
                <Input
                    id="task-due-date"
                    className="h-11 rounded-lg"
                    name="due_date"
                    type="date"
                    required
                    value={form.data.due_date}
                    onChange={(e) => form.setData('due_date', e.target.value)}
                    aria-invalid={!!form.errors.due_date}
                />
                <InputError message={form.errors.due_date} />
            </div>
            <div>
                <label
                    htmlFor="task-checklist"
                    className="mb-1 block text-sm font-medium"
                >
                    Checklist (opsional)
                </label>
                <Select
                    value={form.data.checklist_id || 'none'}
                    onValueChange={(value) =>
                        form.setData(
                            'checklist_id',
                            value === 'none' ? '' : value,
                        )
                    }
                >
                    <SelectTrigger id="task-checklist" className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">Tanpa Checklist</SelectItem>
                        {checklists.map((checklist) => (
                            <SelectItem
                                key={checklist.id}
                                value={String(checklist.id)}
                            >
                                {checklist.title}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.checklist_id} />
            </div>
            <div className="flex flex-col gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    disabled={form.processing}
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : 'Submit'}
                </Button>
            </div>
        </form>
    );
}
