import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { TextArea } from '@/components/ui/input-text-area';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/weddings';
import type { OnboardingPageProps } from '@/types/project/wedding';

const fields = [
    { name: 'wedding_name', label: 'Wedding name', type: 'text' },
    { name: 'bride_name', label: 'Bride name', type: 'text' },
    { name: 'groom_name', label: 'Groom name', type: 'text' },
    { name: 'wedding_date', label: 'Wedding date', type: 'date' },
    { name: 'wedding_end_date', label: 'Wedding end date', type: 'date' },
    { name: 'venue', label: 'Venue', type: 'text' },
    { name: 'address', label: 'Address', type: 'text' },
    { name: 'city', label: 'City', type: 'text' },
] as const;

export default function Onboarding({
    weddingId,
    onboardingInput,
    onboardingTarget,
    expectedCycle,
}: OnboardingPageProps) {
    const reOnboarding = weddingId !== null;
    const form = reOnboarding
        ? { action: onboardingTarget, method: 'post' as const }
        : store.form();
    const input = reOnboarding ? onboardingInput : null;

    return (
        <>
            <Head title="Wedding information" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-6">
                <Heading
                    title="Wedding information"
                    description={
                        reOnboarding
                            ? 'Lengkapi kembali informasi untuk memulai siklus perencanaan baru.'
                            : 'Tell us about your wedding to begin planning.'
                    }
                />
                <Form key={form.action} {...form}>
                    {({ errors, processing }) => (
                        <div className="space-y-6">
                            <InputError message={errors.wedding} />
                            <InputError message={errors.expected_cycle} />
                            {reOnboarding && (
                                <input
                                    type="hidden"
                                    name="expected_cycle"
                                    value={expectedCycle}
                                />
                            )}
                            <div className="grid gap-6 sm:grid-cols-2">
                                {fields.map(({ name, label, type }) => (
                                    <div key={name} className="space-y-2">
                                        <Label htmlFor={name}>{label}</Label>
                                        <Input
                                            id={name}
                                            name={name}
                                            type={type}
                                            required
                                            defaultValue={input?.[name] ?? ''}
                                            maxLength={
                                                type === 'text'
                                                    ? 255
                                                    : undefined
                                            }
                                            min={
                                                name === 'wedding_end_date'
                                                    ? (input?.wedding_date ??
                                                        undefined)
                                                    : undefined
                                            }
                                            aria-invalid={Boolean(errors[name])}
                                            aria-describedby={
                                                errors[name]
                                                    ? `${name}-error`
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id={`${name}-error`}
                                            message={errors[name]}
                                        />
                                    </div>
                                ))}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="initial_guest_count">
                                    Initial guest count (optional)
                                </Label>
                                <Input
                                    id="initial_guest_count"
                                    name="initial_guest_count"
                                    type="number"
                                    min={0}
                                    step={1}
                                    defaultValue={
                                        input?.initial_guest_count === null ||
                                        input?.initial_guest_count === undefined
                                            ? ''
                                            : String(input.initial_guest_count)
                                    }
                                    aria-invalid={Boolean(
                                        errors.initial_guest_count,
                                    )}
                                    aria-describedby="initial-guest-count-error"
                                />
                                <InputError
                                    id="initial-guest-count-error"
                                    message={errors.initial_guest_count}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="description">
                                    Description (optional)
                                </Label>
                                <TextArea
                                    id="description"
                                    name="description"
                                    defaultValue={input?.description ?? ''}
                                    aria-invalid={Boolean(errors.description)}
                                    aria-describedby="description-error"
                                />
                                <InputError
                                    id="description-error"
                                    message={errors.description}
                                />
                            </div>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />} Save wedding
                                information
                            </Button>
                        </div>
                    )}
                </Form>
            </div>
        </>
    );
}
