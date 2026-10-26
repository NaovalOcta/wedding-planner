import { useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { RouteDefinition } from '@/wayfinder';

type Props = {
    action: RouteDefinition<'delete'>;
    confirmation: string;
    label: string;
};
export default function DeleteButton({ action, confirmation, label }: Props) {
    const form = useForm<Record<string, string>>({});
    return (
        <div>
            <Button
                variant="outline"
                size="sm"
                aria-label={label}
                title={label}
                disabled={form.processing}
                onClick={() => {
                    if (form.processing || !window.confirm(confirmation)) {
                        return;
                    }
                    form.submit(action, {
                        preserveScroll: true,
                        onSuccess: () =>
                            toast.success('Data berhasil dihapus.'),
                        onError: () => toast.error('Data tidak dapat dihapus.'),
                    });
                }}
            >
                <Trash2 className="size-4" />
                <span className="sr-only">{label}</span>
            </Button>
            <InputError message={Object.values(form.errors).join(' ')} />
        </div>
    );
}
