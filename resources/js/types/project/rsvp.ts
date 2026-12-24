export const rsvpAttendanceStatus = [
  "confirmed",
  "unable to attend",
];

export type RsvpAttendanceStatusEnum = typeof rsvpAttendanceStatus[number]

export type RsvpExcludeForm = {
  excludeList: "rsvp_id" | "guest_id" | "responded_at" | "change_count" | "confirm_at" | "created_at" | "updated_at"
}

export type RsvpItem = {
  rsvp_id: number,
  guest_id: number,
  attendance_status: RsvpAttendanceStatusEnum,
  change_count: number
  responded_at: Date
  pax_confirmed?: number
  confirm_at?: Date
  created_at: Date
}

export type RsvpSettingItem = {
  max_pax_per_capacity: number
}

export type RsvpArrayProps = {
  rsvps: RsvpItem[]
}

export type RsvpManagementData = {
    id: string;
    attendance_status: string;
    pax_confirmed: number | null;
    responded_at: string | null;
    confirmed_at: string | null;
};

export type RsvpManagementRow = {
    rsvp_id: string;
    guest_id: string;
    guest_name: string;
    relationship: string | null;
    phone: string | null;
    attendance_status: string;
    pax_confirmed: number | null;
    responded_at: string | null;
    confirmed_at: string | null;
    capabilities: {
        overrideRsvp: boolean;
    };
};
