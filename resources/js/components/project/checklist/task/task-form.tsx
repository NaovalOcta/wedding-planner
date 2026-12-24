import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import type { ChecklistTaskState } from '@/components/project/checklist/context';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    taskStatuses,
    taskPriorities,
    type TaskRead,
} from '@/types/project/task';
import { statusLabel } from '@/lib/checklist-task';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

type TaskFormProps = {
    close: () => void;
    drawer: DrawerControls;
    ctm: ChecklistTaskState;
    task?: TaskRead;
    checklistId?: string;
};
export default function TaskForm({
    close,
    drawer,
    ctm,
    task,
    checklistId,
}: TaskFormProps) {
    const expectedCycle = usePlanningCycleVersion();
    const [initial] = useState(() => ({
        expected_cycle: expectedCycle,
        title: task?.title ?? '',
        description: task?.description ?? '',
        status: task ? task.status : 'todo',
        priority: task ? task.priority : 'low',
        due_date: task ? task.due_date : ctm.page.business_date,
        checklist_id: task
            ? task.checklist_id
            : (checklistId ??
              (ctm.page.page_context.kind === 'checklists.show'
                  ? ctm.page.page_context.resource_id
                  : null)),
    }));
    const {
        data: form,
        setData,
        errors,
        processing,
        post,
        patch,
    } = useForm(initial);
    const [failure, setFailure] = useState('');
    const latch = useRef(false);
    const current = useRef({ dirty: false, pending: false });
    current.current = {
        dirty: JSON.stringify(form) !== JSON.stringify(initial),
        pending: processing || latch.current,
    };
    useEffect(
        () =>
            drawer.protect(() =>
                current.current.pending
                    ? 'pending'
                    : current.current.dirty
                      ? 'dirty'
                      : 'clean',
            ),
        [],
    );
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (latch.current || !ctm.begin()) return;
        latch.current = true;
        current.current.pending = true;
        setFailure('');
        const options = {
            headers: { 'X-CTM-Origin': ctm.origin },
            preserveScroll: true,
            onSuccess: (result: Parameters<typeof ctm.expected>[0]) => {
                if (ctm.expected(result)) drawer.complete();
                else
                    setFailure(
                        'Simpan belum dapat dikonfirmasi. Periksa kembali data sebelum mencoba lagi.',
                    );
            },
            onHttpException: (response: { status: number }) => {
                if ([401, 403, 404].includes(response.status)) {
                    drawer.complete();
                    ctm.recover(response.status);
                    return false;
                }
                setFailure(
                    'Permintaan gagal. Data belum dapat dikonfirmasi; periksa kembali sebelum mengulang.',
                );
                return false;
            },
            onNetworkError: () => {
                setFailure(
                    'Koneksi terputus. Periksa data sebelum mencoba simpan lagi.',
                );
                return false;
            },
            onCancel: () =>
                setFailure('Permintaan dibatalkan; periksa kembali data.'),
            onError: (fieldErrors: Record<string, string>) => {
                const key = [
                    'title',
                    'description',
                    'status',
                    'priority',
                    'due_date',
                ].find((name) => fieldErrors[name]);
                requestAnimationFrame(() =>
                    document
                        .querySelector<HTMLElement>(
                            key
                                ? `[role="dialog"] #${key}`
                                : '[role="dialog"] [role="alert"]',
                        )
                        ?.focus(),
                );
            },
            onFinish: () => {
                latch.current = false;
                current.current.pending = false;
                ctm.end();
            },
        };
        (task ? patch : post)(
            task?.urls.update ?? ctm.page.urls.storeTask,
            options,
        );
    }
    return (
        <form className="space-y-4 p-4" onSubmit={submit}>
            {/* Title */}
            <div>
                <label
                    htmlFor="title"
                    className="mb-1 block text-sm font-medium"
                >
                    Title <span className="text-red-500">*</span>
                </label>
                <Input
                    disabled={processing}
                    id="title"
                    name="title"
                    required
                    value={form.title}
                    onChange={(e) =>
                        setData({
                            ...form,
                            title: e.target.value,
                        })
                    }
                    placeholder="Masukkan judul task"
                />
            </div>
            {/* Description */}
            <div>
                <label
                    htmlFor="description"
                    className="mb-1 block text-sm font-medium"
                >
                    Description
                </label>
                <Input
                    disabled={processing}
                    id="description"
                    name="description"
                    value={form.description ?? ''}
                    onChange={(e) =>
                        setData({
                            ...form,
                            description: e.target.value,
                        })
                    }
                    placeholder="Masukkan deskripsi singkat untuk checklist"
                />
            </div>
            {/* Status */}
            <div>
                <label
                    htmlFor="status"
                    className="mb-1 block text-sm font-medium"
                >
                    Status <span className="text-red-500">*</span>
                </label>
                <Select
                    disabled={processing}
                    name="status"
                    value={form.status}
                    onValueChange={(value) =>
                        setData({
                            ...form,
                            status: value as TaskRead['status'],
                        })
                    }
                >
                    <SelectTrigger className="hover:border-accent w-full cursor-pointer capitalize">
                        <SelectValue placeholder="Pilih status" />
                    </SelectTrigger>
                    <SelectContent className="capitalize">
                        {taskStatuses.map((status) => (
                            <SelectItem
                                key={statusLabel(status)}
                                value={status}
                            >
                                {statusLabel(status)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            {/* Priority */}
            <div>
                <label
                    htmlFor="priority"
                    className="mb-1 block text-sm font-medium"
                >
                    Priority <span className="text-red-500">*</span>
                </label>
                <Select
                    disabled={processing}
                    name="priority"
                    value={form.priority}
                    onValueChange={(value) =>
                        setData({
                            ...form,
                            priority: value as TaskRead['priority'],
                        })
                    }
                >
                    <SelectTrigger className="hover:border-accent w-full cursor-pointer">
                        <SelectValue placeholder="Pilih prioritas" />
                    </SelectTrigger>
                    <SelectContent className="capitalize">
                        {[...taskPriorities].reverse().map((priority) => (
                            <SelectItem key={priority} value={priority}>
                                {priority}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            {/* Due date */}
            <div>
                <label
                    htmlFor="due_date"
                    className="mb-1 block text-sm font-medium"
                >
                    Due date <span className="text-red-500">*</span>
                </label>
                <Input
                    disabled={processing}
                    id="due_date"
                    name="due_date"
                    type="date"
                    required
                    value={form.due_date}
                    onChange={(e) =>
                        setData({ ...form, due_date: e.target.value })
                    }
                    className="cursor-pointer"
                />
            </div>
            <div role="alert" aria-live="polite" tabIndex={-1}>
                {Object.values(errors).map((error, index) => (
                    <p key={index} className="text-sm text-red-500">
                        {error}
                    </p>
                ))}
                {failure && <p className="text-sm text-red-500">{failure}</p>}
            </div>
            {/* Action buttons */}
            <div className="flex flex-col justify-start gap-3 pt-2 sm:flex-row">
                <Button
                    variant="outline"
                    type="button"
                    onClick={close}
                    disabled={processing}
                    className="hover:text-accent"
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={processing || ctm.pending}>
                    Submit
                </Button>
            </div>
        </form>
    );
}
