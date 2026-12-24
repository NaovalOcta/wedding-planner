import { BudgetDTO } from './budget';
import { WeddingVendorDTO } from './vendor';
import { EventItem } from './event';
import { EventRundownItem } from './event_rundown';

export type ChecklistTableContentProps = {
    checklist: import('./checklist').ChecklistRead;
    isExpanded: boolean;
    selectedIds: string[];
    toggleSelect: (id: string) => void;
    tasks: import('./task').TaskRead[];
};
export type TaskTableContentProps = {
    tasks: import('./task').TaskRead[];
    selectedIds: string[];
    toggleSelect: (id: string) => void;
};
export type SingleTaskTableContentProps = {
    task: import('./task').TaskRead;
    selectedIds: string[];
    toggleSelect: (id: string) => void;
};

export type BudgetTableContentProps = {
    budgets: BudgetDTO[];
    selectedIds: string[];
    toggleSelect: (budgetId: string) => void;
};

export type SingleBudgetTableContentProps = {
    budget: BudgetDTO;
    selectedIds: string[];
    toggleSelect: (budgetId: string) => void;
};

export type VendorTableContentProps = {
    vendors: WeddingVendorDTO[];
    selectedIds: string[];
    toggleSelect: (vendorId: string) => void;
};

export type SingleVendorTableContentProps = {
    vendor: WeddingVendorDTO;
    selectedIds: string[];
    toggleSelect: (vendorId: string) => void;
};

export type AppointmentTableContentProps =
    import('@/components/project/appointment/table').AppointmentTableProps;

export type GuestTableActions = {
    onEdit: (guest: import('./guest').GuestManagementRow) => void;
    onRemove: (guest: import('./guest').GuestManagementRow) => void;
    onRestore: (guest: import('./guest').GuestManagementRow) => void;
    onReissue: (guest: import('./guest').GuestManagementRow) => void;
};

export type GuestTableContentProps = {
    guests: import('./guest').GuestManagementRow[];
    selectedIds: string[];
    toggleSelect: (guestId: string) => void;
    showTemplate: string;
    actions: GuestTableActions;
};

export type SingleGuestTableContentProps = {
    guest: import('./guest').GuestManagementRow;
    selectedIds: string[];
    toggleSelect: (guestId: string) => void;
    showTemplate: string;
    actions: GuestTableActions;
};

export type EventTableContentProps = {
    events: EventItem[];
    selectedIds: number[];
    toggleSelect: (eventId: number) => void;
};

export type SingleEventTableContentProps = {
    event: EventItem;
    selectedIds: number[];
    toggleSelect: (eventId: number) => void;
};

export type RsvpTableActions = {
    onOverride: (rsvp: import('./rsvp').RsvpManagementRow) => void;
};

export type RsvpTableContentProps = {
    rsvps: import('./rsvp').RsvpManagementRow[];
    actions: RsvpTableActions;
};

export type SingleRsvpTableContentProps = {
    rsvp: import('./rsvp').RsvpManagementRow;
    actions: RsvpTableActions;
};

export type EventRundownTableContentProps = {
    eventRundowns: EventRundownItem[];
    selectedIds: number[];
    toggleSelect: (eventRundownId: number) => void;
};

export type SingleEventRundownTableContentProps = {
    eventRundown: EventRundownItem;
    selectedIds: number[];
    toggleSelect: (eventRundownId: number) => void;
};
