import { formatMoney, resourceId } from './budget';

export const vendorBookingLabels = {
    not_booked: 'Not Booked',
    booked: 'Booked',
    cancelled: 'Cancelled',
};
export const vendorPriorityLabels = {
    low: 'Low',
    medium: 'Medium',
    high: 'High',
    urgent: 'Urgent',
};

export function vendorMoney(value: string | null): string {
    return value === null ? '—' : formatMoney(value);
}

export function vendorDate(value: string | null): string {
    if (!value || !Number.isFinite(Date.parse(value))) return '—';
    return new Date(value).toLocaleDateString('id-ID', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

export function vendorQuery(filters: object): string {
    const allowed = [
        'q',
        'budget_category_id',
        'booking_status',
        'priority',
        'sort',
        'direction',
        'page',
        'per_page',
        'budget_q',
        'budget_page',
        'budget_per_page',
        'budget_match_category_id',
    ];
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(filters)) {
        if (
            !allowed.includes(key) ||
            value === undefined ||
            value === null ||
            value === ''
        )
            continue;
        if (key === 'budget_category_id' || key === 'budget_match_category_id')
            resourceId(value);
        query.set(key, String(value));
    }
    return query.toString();
}

export type VendorDraft = {
    vendor_name: string;
    category: string;
    custom_category_name: string;
    booking_status: string;
    priority: string;
    agreed_price: string;
    budget_id: string;
    contact_person: string;
    phone_number: string;
    email: string;
    notes: string;
};

export function vendorPayload(
    draft: VendorDraft,
    original?: VendorDraft,
    expectedCycle = '',
): Record<string, string | null> {
    const result: Record<string, string | null> = {
        expected_cycle: expectedCycle,
    };
    for (const key of [
        'vendor_name',
        'booking_status',
        'priority',
        'agreed_price',
        'budget_id',
        'contact_person',
        'phone_number',
        'email',
        'notes',
    ] as const) {
        if (!original || draft[key] !== original[key])
            result[key] =
                draft[key] === '' &&
                !['vendor_name', 'booking_status', 'priority'].includes(key)
                    ? null
                    : draft[key];
    }
    if (
        !original ||
        draft.category !== original.category ||
        draft.custom_category_name !== original.custom_category_name
    ) {
        if (draft.category === '__draft__')
            result.custom_category_name = draft.custom_category_name;
        else if (draft.category)
            result.budget_category_id = resourceId(draft.category);
    }
    return result;
}

export function vendorSelection(
    current: string[],
    targets: string[],
): string[] {
    const ids = [...new Set(targets.map(resourceId))];
    return ids.length > 50 ? current : ids;
}

export function vendorRecovery(
    page: number,
    lastPage: number,
    attempted: boolean,
): number | null {
    return !attempted && page > Math.max(1, lastPage)
        ? Math.max(1, lastPage)
        : null;
}
export function vendorRange(meta: {
    from: number | null;
    to: number | null;
    total: number;
}): string {
    if (meta.total === 0) return 'Menampilkan 0 dari 0 Vendor';
    if (meta.from === null || meta.to === null)
        return `Menampilkan data dari ${meta.total} Vendor`;
    return `Menampilkan ${meta.from}–${meta.to} dari ${meta.total} Vendor`;
}
