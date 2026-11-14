import type {
    WeddingEditableData,
    WeddingFormValues,
} from '../types/project/wedding';

export function toWeddingFormValues(
    wedding?: WeddingEditableData,
): WeddingFormValues {
    return {
        wedding_name: wedding?.wedding_name ?? '',
        bride_name: wedding?.bride_name ?? '',
        groom_name: wedding?.groom_name ?? '',
        wedding_date: wedding?.wedding_date ?? '',
        wedding_end_date: wedding?.wedding_end_date ?? '',
        venue: wedding?.venue ?? '',
        city: wedding?.city ?? '',
        address: wedding?.address ?? '',
        description: wedding?.description ?? '',
    };
}

export function toWeddingPayload(values: WeddingFormValues) {
    return {
        wedding_name: values.wedding_name,
        bride_name: values.bride_name,
        groom_name: values.groom_name,
        wedding_date: values.wedding_date,
        wedding_end_date: values.wedding_end_date,
        venue: values.venue,
        city: values.city,
        address: values.address,
        description:
            values.description.trim() === '' ? null : values.description,
    };
}

type WeddingField = {
    name:
        | keyof WeddingFormValues
        | 'initial_guest_count';
    label: string;
    type?: 'date' | 'number' | 'textarea';
    optional?: boolean;
    fullWidth?: boolean;
};

export const weddingInformationSections: {
    title: string;
    description: string;
    fields: WeddingField[];
}[] = [
    {
        title: 'Wedding & Couple Information',
        description: 'Nama proyek pernikahan dan kedua mempelai.',
        fields: [
            { name: 'wedding_name', label: 'Wedding Name', fullWidth: true },
            { name: 'bride_name', label: 'Bride Name' },
            { name: 'groom_name', label: 'Groom Name' },
        ],
    },
    {
        title: 'Wedding Date Information',
        description: 'Tanggal selesai boleh sama dengan tanggal mulai.',
        fields: [
            { name: 'wedding_date', label: 'Wedding Date', type: 'date' },
            {
                name: 'wedding_end_date',
                label: 'Wedding End Date',
                type: 'date',
            },
        ],
    },
    {
        title: 'Wedding Location Information',
        description: 'Lengkapi venue, kota, dan alamat pernikahan.',
        fields: [
            { name: 'venue', label: 'Venue' },
            { name: 'city', label: 'City' },
            { name: 'address', label: 'Address', fullWidth: true },
        ],
    },
    {
        title: 'Additional Wedding Information',
        description: 'Informasi tambahan berikut boleh dikosongkan.',
        fields: [
            {
                name: 'description',
                label: 'Description',
                type: 'textarea',
                optional: true,
                fullWidth: true,
            },
            {
                name: 'initial_guest_count',
                label: 'Initial Guest Count',
                type: 'number',
                optional: true,
            },
        ],
    },
];

/** Fields exposed by the normal edit experience; the estimate stays read-only. */
export const weddingInformationEditSections = weddingInformationSections.map(
    (section) => ({
        ...section,
        fields: section.fields.filter((field) => field.name !== 'initial_guest_count'),
    }),
);
