import { BudgetDTO } from './budget';
import { WeddingVendorDTO } from './vendor';
import { GuestItem } from './guest';
import { EventItem } from './event';
import { RsvpItem } from './rsvp';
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

export type GuestTableContentProps = {
    guests: GuestItem[];
    selectedIds: number[];
    toggleSelect: (guestId: number) => void;
};

export type SingleGuestTableContentProps = {
    guest: GuestItem;
    selectedIds: number[];
    toggleSelect: (guestId: number) => void;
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

export type RsvpTableContentProps = {
    rsvps: RsvpItem[];
    selectedIds: number[];
    toggleSelect: (rsvpId: number) => void;
};

export type SingleRsvpTableContentProps = {
    rsvp: RsvpItem;
    selectedIds: number[];
    toggleSelect: (rsvpId: number) => void;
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
