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

/** Exact decimal-string id preserved from the backend (no Number coercion). */
export type WeddingInformation = WeddingEditableData & { id: string };

export type WeddingFormValues = Omit<
    WeddingEditableData,
    'description' | 'initial_guest_count'
> & { description: string };

export type OnboardingPageProps =
    | { weddingId: null; onboardingInput: []; onboardingTarget: null; expectedCycle: null }
    | { weddingId: string; onboardingInput: WeddingEditableData; onboardingTarget: string; expectedCycle: string };

export type WeddingInformationPageProps = {
    wedding: WeddingInformation;
    permissions: { update: boolean };
    canReset: boolean;
    resetTarget: string | null;
};
