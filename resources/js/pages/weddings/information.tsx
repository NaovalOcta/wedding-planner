import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import WeddingInformationForm from '@/components/project/wedding/wedding-information-form';
import WeddingInformationView from '@/components/project/wedding/wedding-information-view';
import WeddingResetDialog from '@/components/project/wedding/wedding-reset-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    toWeddingFormValues,
    toWeddingPayload,
} from '@/lib/wedding-information';
import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { show, update } from '@/routes/weddings';
import type { NavigationContext } from '@/types/navigation';
import type { WeddingInformationPageProps } from '@/types/project/wedding';

export default function Information({
    wedding,
    permissions,
    canReset,
    resetTarget,
}: WeddingInformationPageProps) {
    const [editing, setEditing] = useState(false);
    const editButton = useRef<HTMLButtonElement>(null);
    const { props } = usePage<{ navigationContext?: NavigationContext | null }>();
    const expectedCycle = props.navigationContext?.planningCycleVersion ?? '';
    const form = useForm({ ...toWeddingFormValues(wedding), expected_cycle: expectedCycle });
    const canEdit = editing && permissions.update;
    const showUrl = withStringRouteIds(show.url)({ wedding: wedding.id });
    const updateUrl = withStringRouteIds(update.url)(
        { wedding: wedding.id },
        { query: { settings_context: 'wedding-information' } },
    );
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: showUrl },
            { title: 'Wedding Information', href: showUrl },
        ],
    });

    return (
        <>
            <Head title="Wedding Information" />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-8">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 wrap-anywhere">
                        <h1 className="text-2xl font-semibold">
                            Wedding Information
                        </h1>
                        <Heading
                            variant="small"
                            title={
                                canEdit
                                    ? 'Edit informasi pernikahan'
                                    : 'Informasi pernikahan'
                            }
                            description={wedding.wedding_name}
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {permissions.update && !canEdit && (
                            <Button
                                ref={editButton}
                                onClick={() => {
                                    form.setDefaults({ ...toWeddingFormValues(wedding), expected_cycle: expectedCycle });
                                    form.setData({ ...toWeddingFormValues(wedding), expected_cycle: expectedCycle });
                                    form.clearErrors();
                                    setEditing(true);
                                }}
                            >
                                <Pencil className="size-4" />
                                Edit
                            </Button>
                        )}
                        <WeddingResetDialog
                            canReset={canReset}
                            resetTarget={resetTarget}
                            expectedCycle={expectedCycle}
                            weddingName={wedding.wedding_name}
                        />
                    </div>
                </div>
                {canEdit ? (
                    <form
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (form.processing) {
                                return;
                            }
                            form.transform((data) => ({
                                ...toWeddingPayload(data),
                                expected_cycle: data.expected_cycle,
                            }));
                            form.submit({ url: updateUrl, method: 'put' }, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    setEditing(false);
                                    requestAnimationFrame(() => editButton.current?.focus());
                                    toast.success(
                                        'Informasi Wedding berhasil disimpan.',
                                    );
                                },
                                onError: (errors) =>
                                    toast.error(
                                        (errors?.expected_cycle as string | undefined) ??
                                            'Informasi belum tersimpan. Periksa formulir.',
                                    ),
                            });
                        }}
                    >
                        <input
                            type="hidden"
                            name="expected_cycle"
                            value={expectedCycle}
                            readOnly
                        />
                        <WeddingInformationForm
                            values={form.data}
                            errors={form.errors}
                            processing={form.processing}
                            onChange={(name, value) =>
                                form.setData(name, value)
                            }
                        />
                        <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing}
                                onClick={() => {
                                    form.resetAndClearErrors();
                                    setEditing(false);
                                    requestAnimationFrame(() =>
                                        editButton.current?.focus(),
                                    );
                                }}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing && <Spinner />}
                                {form.processing
                                    ? 'Menyimpan...'
                                    : 'Simpan Perubahan'}
                            </Button>
                        </div>
                    </form>
                ) : (
                    <WeddingInformationView wedding={wedding} />
                )}
            </div>
        </>
    );
}
