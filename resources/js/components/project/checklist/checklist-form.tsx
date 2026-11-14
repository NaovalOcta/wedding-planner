import { useEffect, useRef, useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { DrawerControls } from '@/hooks/use-drawer-form';
import type { ChecklistTaskState } from '@/components/project/checklist/context';
import type { ChecklistRead } from '@/types/project/checklist';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';

type ChecklistFormProps = {
    close: () => void;
    drawer: DrawerControls;
    ctm: ChecklistTaskState;
    checklist?: ChecklistRead;
};
export default function ChecklistForm({
    close,
    drawer,
    ctm,
    checklist,
}: ChecklistFormProps) {
    const expectedCycle = usePlanningCycleVersion();
    const [initial] = useState(() => ({
        expected_cycle: expectedCycle,
        title: checklist?.title ?? '',
        description: checklist?.description ?? '',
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
        (checklist ? patch : post)(
            checklist?.urls.update ?? ctm.page.urls.storeChecklist,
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
                    placeholder="Masukkan judul Checlist"
                />
            </div>
            {/* Description */}
            <div>
                <label
                    htmlFor="description"
                    className="mb-1 block text-sm font-medium"
                >
                    Description <span className="text-red-500">*</span>
                </label>
                <Input
                    disabled={processing}
                    id="description"
                    name="description"
                    required
                    value={form.description ?? ''}
                    onChange={(e) =>
                        setData({
                            ...form,
                            description: e.target.value,
                        })
                    }
                    placeholder="Masukkan Deskripsi singkat untuk Checklist"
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
