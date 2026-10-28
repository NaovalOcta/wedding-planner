import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import WeddingInformationForm from '@/components/project/wedding/wedding-information-form';
import WeddingInformationView from '@/components/project/wedding/wedding-information-view';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    toWeddingFormValues,
    toWeddingPayload,
} from '@/lib/wedding-information';
import { show, update } from '@/routes/weddings';
import { show as informationShow } from '@/routes/weddings/information';
import type { WeddingContext } from '@/types/project/checklist-task';
import type { WeddingInformationPageProps } from '@/types/project/wedding';

export default function Information({
    wedding,
    permissions,
}: WeddingInformationPageProps) {
    const [editing, setEditing] = useState(false);
    const editButton = useRef<HTMLButtonElement>(null);
    const form = useForm(toWeddingFormValues(wedding));
    const canEdit = editing && permissions.update;
    setLayoutProps({
        breadcrumbs: [
            { title: 'Dashboard', href: show(wedding.id) },
            { title: 'Wedding Information', href: informationShow(wedding.id) },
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
                    {permissions.update && !canEdit && (
                        <Button
                            ref={editButton}
                            onClick={() => {
                                form.setDefaults(toWeddingFormValues(wedding));
                                form.setData(toWeddingFormValues(wedding));
                                form.clearErrors();
                                setEditing(true);
                            }}
                        >
                            <Pencil className="size-4" />
                            Edit
                        </Button>
                    )}
                </div>
                {canEdit ? (
                    <form
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (form.processing) {
                                return;
                            }
                            form.transform(toWeddingPayload);
                            form.submit(update(wedding.id), {
                                preserveScroll: true,
                                onSuccess: (page) => {
                                    const saved = page.props.wedding as
                                        | WeddingContext
                                        | undefined;
                                    if (
                                        page.component === 'dashboard' &&
                                        saved?.id === wedding.id
                                    ) {
                                        toast.success(
                                            'Informasi Wedding berhasil disimpan.',
                                        );
                                    }
                                },
                                onError: () =>
                                    toast.error(
                                        'Informasi belum tersimpan. Periksa formulir.',
                                    ),
                            });
                        }}
                    >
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
