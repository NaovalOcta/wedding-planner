import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import WeddingInformationForm from '@/components/project/wedding/wedding-information-form';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    toWeddingFormValues,
    toWeddingPayload,
} from '@/lib/wedding-information';
import { store } from '@/routes/weddings';
import { complete, create } from '@/routes/weddings/onboarding';
import type { WeddingContext } from '@/types/project/checklist-task';
import type { OnboardingPageProps } from '@/types/project/wedding';

export default function Onboarding(props: OnboardingPageProps) {
    return <OnboardingForm key={props.weddingId ?? 'initial'} {...props} />;
}

function OnboardingForm({ weddingId }: OnboardingPageProps) {
    const form = useForm(toWeddingFormValues());
    const isInitial = weddingId === null;
    const title = isInitial
        ? 'Buat Wedding Project'
        : 'Lengkapi Wedding Project';
    setLayoutProps({
        breadcrumbs: [{ title: 'Pengaturan Wedding', href: create() }],
    });

    return (
        <>
            <Head title={title} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 sm:p-8">
                <h1 className="text-2xl font-semibold">{title}</h1>
                <Heading
                    variant="small"
                    title={
                        isInitial
                            ? 'Initial Wedding Onboarding'
                            : 'Wedding Re-onboarding'
                    }
                    description={
                        isInitial
                            ? 'Isi informasi berikut untuk memulai proyek pernikahan Anda.'
                            : 'Masukkan informasi baru untuk melengkapi proyek pernikahan yang sama.'
                    }
                />
                <form
                    className="space-y-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (form.processing) {
                            return;
                        }
                        form.transform(toWeddingPayload);
                        form.submit(isInitial ? store() : complete(weddingId), {
                            preserveScroll: true,
                            onSuccess: (page) => {
                                const saved = page.props.wedding as
                                    | WeddingContext
                                    | undefined;
                                if (
                                    page.component === 'dashboard' &&
                                    saved &&
                                    (isInitial || saved.id === weddingId)
                                ) {
                                    toast.success(
                                        'Wedding Project berhasil disimpan.',
                                    );
                                }
                            },
                            onError: () =>
                                toast.error(
                                    'Wedding belum tersimpan. Periksa formulir.',
                                ),
                        });
                    }}
                >
                    <WeddingInformationForm
                        values={form.data}
                        errors={form.errors}
                        processing={form.processing}
                        onChange={(name, value) => form.setData(name, value)}
                    />
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="w-full sm:w-auto"
                        >
                            {form.processing && <Spinner />}
                            {form.processing
                                ? 'Menyimpan...'
                                : isInitial
                                  ? 'Buat Wedding Project'
                                  : 'Selesaikan Pengaturan'}
                        </Button>
                    </div>
                </form>
            </div>
        </>
    );
}
