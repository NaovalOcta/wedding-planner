import { BudgetItem } from './budget';
import { VendorItem } from './vendor';
import { AppointmentItem } from './appointment';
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
    budgets: BudgetItem[];
    selectedIds: number[];
    toggleSelect: (budgetId: number) => void;
};

export type SingleBudgetTableContentProps = {
    budget: BudgetItem;
    selectedIds: number[];
    toggleSelect: (budgetId: number) => void;
};

export type VendorTableContentProps = {
    vendors: VendorItem[];
    selectedIds: number[];
    toggleSelect: (vendorId: number) => void;
};

export type SingleVendorTableContentProps = {
    vendor: VendorItem;
    selectedIds: number[];
    toggleSelect: (vendorId: number) => void;
};

export type AppointmentTableContentProps = {
    appointments: AppointmentItem[];
    selectedIds: number[];
    toggleSelect: (appointmentId: number) => void;
};

export type SingleAppointmentTableContentProps = {
    appointment: AppointmentItem;
    selectedIds: number[];
    toggleSelect: (appointmentId: number) => void;
};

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
