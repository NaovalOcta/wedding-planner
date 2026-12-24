import { RsvpItem } from "@/types/project/rsvp";

export const rsvpDummy: RsvpItem[] = [
  {
    rsvp_id: 1,
    guest_id: 1,
    attendance_status: "confirmed",
    change_count: 1,
    responded_at: new Date(),
    pax_confirmed: 1,
    confirm_at: new Date(),
    created_at: new Date(),
  },
  {
    rsvp_id: 2,
    guest_id: 2,
    attendance_status: "confirmed",
    change_count: 1,
    responded_at: new Date(),
    pax_confirmed: 1,
    confirm_at: new Date(),
    created_at: new Date(),
  },
  {
    rsvp_id: 3,
    guest_id: 3,
    attendance_status: "confirmed",
    change_count: 2,
    responded_at: new Date(),
    pax_confirmed: 2,
    confirm_at: new Date(),
    created_at: new Date(),
  },
  {
    rsvp_id: 4,
    guest_id: 4,
    attendance_status: "unable to attend",
    change_count: 1,
    responded_at: new Date(),
    pax_confirmed: 1,
    confirm_at: new Date(),
    created_at: new Date(),
  },
  {
    rsvp_id: 5,
    guest_id: 5,
    attendance_status: "unable to attend",
    change_count: 1,
    responded_at: new Date(),
    pax_confirmed: 1,
    confirm_at: new Date(),
    created_at: new Date(),
  }
];