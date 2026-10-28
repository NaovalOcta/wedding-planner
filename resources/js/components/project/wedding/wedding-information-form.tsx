import { useEffect, useRef } from 'react';
import InputError from '@/components/input-error';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { weddingInformationSections } from '@/lib/wedding-information';
import type { WeddingFormValues } from '@/types/project/wedding';

type Props = {
    values: WeddingFormValues;
    errors: Partial<Record<string, string>>;
    processing: boolean;
    onChange: (name: keyof WeddingFormValues, value: string) => void;
};

export default function WeddingInformationForm({
    values,
    errors,
    processing,
    onChange,
}: Props) {
    const fields = useRef<HTMLFieldSetElement>(null);
    const summary = useRef<HTMLDivElement>(null);
    const hasErrors = Object.values(errors).some(Boolean);

    useEffect(() => {
        if (Object.values(errors).some(Boolean)) {
            const invalid = fields.current?.querySelector<HTMLElement>(
                '[aria-invalid="true"]',
            );
            (invalid ?? summary.current)?.focus();
        }
    }, [errors]);

    return (
        <fieldset
            ref={fields}
            disabled={processing}
            className="min-w-0 space-y-6"
        >
            <legend className="sr-only">Wedding Information</legend>
            {hasErrors && (
                <div
                    ref={summary}
                    role="alert"
                    tabIndex={-1}
                    className="border-destructive text-destructive rounded-md border p-4 text-sm"
                >
                    Periksa kembali formulir. Informasi belum disimpan.
                    <InputError message={errors.wedding} />
                </div>
            )}
            {weddingInformationSections.map((section, sectionIndex) => (
                <Card
                    key={section.title}
                    role="group"
                    aria-labelledby={`wedding-section-${sectionIndex}`}
                >
                    <CardHeader>
                        <CardTitle>
                            <h2 id={`wedding-section-${sectionIndex}`}>
                                {section.title}
                            </h2>
                        </CardTitle>
                        <CardDescription>{section.description}</CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-5 sm:grid-cols-2">
                        {section.fields.map((field) => {
                            const id = `wedding-${field.name}`;
                            const inputProps = {
                                id,
                                name: field.name,
                                value: values[field.name],
                                required: !field.optional,
                                'aria-invalid': !!errors[field.name],
                                'aria-describedby': errors[field.name]
                                    ? `${id}-error`
                                    : undefined,
                                onChange: (
                                    event: React.ChangeEvent<
                                        HTMLInputElement | HTMLTextAreaElement
                                    >,
                                ) => onChange(field.name, event.target.value),
                            };
                            return (
                                <div
                                    key={field.name}
                                    className={`min-w-0 space-y-2 ${field.fullWidth ? 'sm:col-span-2' : ''}`}
                                >
                                    <Label htmlFor={id}>
                                        {field.label}
                                        <span className="text-muted-foreground text-xs font-normal">
                                            (
                                            {field.optional
                                                ? 'opsional'
                                                : 'wajib'}
                                            )
                                        </span>
                                    </Label>
                                    {field.type === 'textarea' ? (
                                        <textarea
                                            {...inputProps}
                                            rows={4}
                                            className="border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:border-destructive w-full min-w-0 rounded-md border bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:ring-[3px] disabled:opacity-50 md:text-sm"
                                        />
                                    ) : (
                                        <Input
                                            {...inputProps}
                                            type={field.type ?? 'text'}
                                            maxLength={
                                                field.type ? undefined : 255
                                            }
                                            min={
                                                field.type === 'number'
                                                    ? 0
                                                    : field.name ===
                                                        'wedding_end_date'
                                                      ? values.wedding_date ||
                                                        undefined
                                                      : undefined
                                            }
                                            step={
                                                field.type === 'number'
                                                    ? 1
                                                    : undefined
                                            }
                                        />
                                    )}
                                    <InputError
                                        id={`${id}-error`}
                                        message={errors[field.name]}
                                    />
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>
            ))}
        </fieldset>
    );
}
