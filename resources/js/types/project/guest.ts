export const guestRelationship = [
  "family",
  "friend",
  "coworker",
  "relative",
  "acquaintance",
  "other"
];

export type guestRelationshipEnum = typeof guestRelationship[number]

export type GuestExcludeForm = {
  excludeList: "guest_id" | "guest_group" | "removed_at" | "created_at" | "updated_at"
}

export type GuestItem = {
  guest_id: number,
  guest_group: number
  name: string,
  relationship: guestRelationshipEnum
  guest_contact: {
    email?: string,
    phone_number: string,
  },
  notes?: string,
  removed_at?: Date,
  created_at: Date
  updated_at: Date
}

export type GuestArrayProps = {
  guests: GuestItem[]
}

export type GuestManagementRow = {
    id: string;
    name: string;
    relationship: string | null;
    created_at: string | null;
    phone: string | null;
    state: string;
    rsvp: import('./rsvp').RsvpManagementData | null;
    email?: string | null;
    notes?: string | null;
    removal_reason?: string | null;
    moderation_version?: number;
    delivery_status?: string;
    reconfirmation_expires_at?: string | null;
    capabilities: {
        correctName: boolean;
        overrideRsvp: boolean;
        previewRemoval: boolean;
        remove: boolean;
        restore: boolean;
        reissue: boolean;
    };
};
