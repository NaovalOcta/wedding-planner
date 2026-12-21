export const vendorCategory = [
    'venue',
    'catering',
    'decoration',
    'documentation',
    'make up',
    'attire',
    'entertaintment',
    'souvenir',
    'other',
];

export const bookingStatus = [
    'potential',
    'contacted',
    'negotiation',
    'booked',
    'finished',
    'canceled',
];

export const paymentStatus = ['unpaid', 'paid'];

export type vendorCategoryEnum = (typeof vendorCategory)[number] | undefined;
export type bookingStatusEnum = (typeof bookingStatus)[number] | undefined;
export type paymentStatusEnum = (typeof paymentStatus)[number] | undefined;

export type VendorItem = {
    wedding_vendor_id: number;
    vendor_name: string;
    vendor_category: vendorCategoryEnum;
    booking_status: bookingStatusEnum;
    payment_status: paymentStatusEnum;
    email?: string;
    contact_person?: string;
    phone_number?: string;
    agreed_price?: number;
    notes?: string;
    created_at: Date;
    updated_at: Date;
};

export type VendorArrayProps = {
    vendors: VendorItem[];
};

export type WeddingVendorDTO = {
    id: string;
    vendor_name: string;
    budget_category: { id: string; name: string; is_predefined: boolean };
    budget_id: string | null;
    budget: {
        id: string;
        name: string;
        budget_category_id: string;
        budget_category_name: string;
    } | null;
    financial_sync_state: 'pending_review' | 'enabled' | 'blocked';
    financial_sync_reason: string | null;
    can_edit_agreement: boolean;
    deletion_fingerprint: string | null;
    obligation: {
        eligible: boolean;
        fingerprint: string | null;
        paid_amount: string | null;
    };
    booking_status: 'not_booked' | 'booked' | 'cancelled';
    priority: 'low' | 'medium' | 'high' | 'urgent';
    agreed_price: string | null;
    contact_person: string | null;
    phone_number: string | null;
    email: string | null;
    notes: string | null;
    created_at: string | null;
    updated_at: string | null;
    permissions: { update: boolean; delete: boolean };
};

export type WeddingVendorFilters = {
    q: string;
    budget_category_id?: string;
    booking_status?: WeddingVendorDTO['booking_status'];
    priority?: WeddingVendorDTO['priority'];
    sort:
        | 'vendor_name'
        | 'category'
        | 'booking_status'
        | 'priority'
        | 'agreed_price'
        | 'contact_person'
        | 'phone_number'
        | 'email'
        | 'created_at'
        | 'updated_at';
    direction: 'asc' | 'desc';
    page: number;
    per_page: number;
    budget_q?: string;
    budget_page?: number;
    budget_per_page?: number;
    budget_match_category_id?: string;
};

export type VendorBudgetSelector = {
    data: {
        id: string;
        name: string;
        budget_category_id: string;
        budget_category_name: string;
    }[];
    links: { url: string | null; label: string; active: boolean }[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
};

export type WeddingVendorIndexProps = {
    [key: string]: unknown;
    weddingId: string;
    vendors: {
        data: WeddingVendorDTO[];
        links: { url: string | null; label: string; active: boolean }[];
        meta: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    budgetSelector?: VendorBudgetSelector;
    filters: WeddingVendorFilters;
    defaults: {
        budget_category_id: string | null;
        booking_status: WeddingVendorDTO['booking_status'];
        priority: WeddingVendorDTO['priority'];
    };
    availableCategories: (WeddingVendorDTO['budget_category'] & {
        permissions: { update: boolean; delete: boolean };
    })[];
    permissions: { create: boolean; create_custom_category: boolean };
};
