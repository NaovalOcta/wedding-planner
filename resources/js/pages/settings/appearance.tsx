import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { edit } from '@/routes/appearance';

export default function Appearance() {
    return (
        <>
            <Head title="Appearance settings" />
            <h1 className="sr-only">Appearance settings</h1>
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Appearance settings"
                    description="WIT.ID always uses Light Mode, regardless of your device settings."
                />
                <AppearanceTabs />
            </div>
        </>
    );
}
Appearance.layout = {
    breadcrumbs: [{ title: 'Appearance settings', href: edit() }],
};
