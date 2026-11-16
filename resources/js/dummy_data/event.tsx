import { EventItem } from "@/types/project/event";
import { emptyEventRundownDummy, eventRundownDummy } from "./event_rundown";

export const eventDummy: EventItem[] = [
  {
    event_id: 1,
    title: "Event A",
    description: "Deskripsi Event A",
    start_at: new Date("2027-01-20T10:00:00"),
    end_at: new Date("2027-01-20T12:00:00"),
    status: "planned",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: emptyEventRundownDummy
  },
  {
    event_id: 2,
    title: "Event B",
    description: "Deskripsi Event B",
    start_at: new Date("2027-05-25T15:00:00"),
    end_at: new Date("2027-05-25T20:00:00"),
    status: "finished",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  },
  {
    event_id: 3,
    title: "Event C",
    description: "Deskripsi Event C",
    start_at: new Date("2027-03-15T09:00:00"),
    end_at: new Date("2027-03-15T12:00:00"),
    status: "planned",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  },
  {
    event_id: 4,
    title: "Event D",
    description: "Deskripsi Event D",
    start_at: new Date("2027-07-10T11:00:00"),
    end_at: new Date("2027-07-10T12:00:00"),
    status: "pending",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  },
  {
    event_id: 5,
    title: "Event E",
    description: "Deskripsi Event E",
    start_at: new Date("2027-08-20T14:00:00"),
    end_at: new Date("2027-08-20T20:00:00"),
    status: "finished",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  },
  {
    event_id: 6,
    title: "Event F",
    description: "Deskripsi Event F",
    start_at: new Date("2027-07-10T10:00:00"),
    end_at: new Date("2027-07-10T12:00:00"),
    status: "planned",
    cancellation_reason: "",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  },
  {
    event_id: 7,
    title: "Event G",
    description: "Deskripsi Event G",
    start_at: new Date("2027-04-20T09:00:00"),
    end_at: new Date("2027-04-20T12:00:00"),
    status: "canceled",
    cancellation_reason: "Catatan Event G",
    location: "Jakarta",
    created_at: new Date(),
    updated_at: new Date(),
    eventRundown: eventRundownDummy
  }
];