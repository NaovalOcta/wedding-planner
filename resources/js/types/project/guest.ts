export const guestRelationship = [
  "family",
  "friend",
  "coworker",
  "relative",
  "acquaintance",
  "other"
];

export type guestRelationshipEnum = typeof guestRelationship[number]

export type GuestItem = {
  guest_id: number,
  guest_group: number
  name: string,
  relationship: string
  guest_contact: {
    email?: string,
    phone_number?: string,
  },
  notes?: string,
  removed_at?: Date,
  created_at: Date
  updated_at: Date
}

export type GuestArrayProps = {
  guests: GuestItem[]
}