export const eventStatus = [
  "pending",
  "planned",
  "finished",
  "canceled",
];

export type eventStatusEnum = typeof eventStatus[number]

export type EventItem = {
  event_id: number
  title: string
  description?: string
  start_at: Date
  end_at: Date
  status: eventStatusEnum
  location?: string
  cancellation_reason?: string,
  created_at: Date
  updated_at: Date
}

export type EventArrayProps = {
  events: EventItem[]
}