import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { displayDate } from '@/lib/checklist-task';
import { weddingInformationSections } from '@/lib/wedding-information';
import type { WeddingEditableData } from '@/types/project/wedding';

export default function WeddingInformationView({
    wedding,
}: {
    wedding: WeddingEditableData;
}) {
    return (
        <div className="space-y-6">
            {weddingInformationSections.map((section) => (
                <Card key={section.title}>
                    <CardHeader>
                        <CardTitle>
                            <h2>{section.title}</h2>
                        </CardTitle>
                        <CardDescription>{section.description}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-5 sm:grid-cols-2">
                            {section.fields.map((field) => {
                                const value = wedding[field.name];
                                return (
                                    <div
                                        key={field.name}
                                        className={`min-w-0 space-y-1 ${field.fullWidth ? 'sm:col-span-2' : ''}`}
                                    >
                                        <dt className="text-muted-foreground text-sm">
                                            {field.label}
                                        </dt>
                                        <dd className="wrap-anywhere whitespace-pre-wrap">
                                            {value === null || value === ''
                                                ? 'Belum diisi'
                                                : field.type === 'date'
                                                  ? displayDate(String(value))
                                                  : value}
                                        </dd>
                                    </div>
                                );
                            })}
                        </dl>
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}
