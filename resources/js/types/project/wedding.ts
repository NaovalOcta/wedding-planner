export type WeddingEditableData = {
    wedding_name: string;
    bride_name: string;
    groom_name: string;
    wedding_date: string;
    wedding_end_date: string;
    venue: string;
    city: string;
    address: string;
    description: string | null;
    initial_guest_count: number | null;
};

export type WeddingInformation = WeddingEditableData & { id: number };

export type WeddingFormValues = Omit<
    WeddingEditableData,
    'description' | 'initial_guest_count'
> & { description: string; initial_guest_count: string };

export type OnboardingPageProps =
    | { weddingId: null; onboardingInput: [] }
    | { weddingId: number; onboardingInput: [] };

export type WeddingInformationPageProps = {
    wedding: WeddingInformation;
    permissions: { update: boolean };
};
