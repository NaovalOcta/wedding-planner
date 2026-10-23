export const appointmentStatus = [
  "planned",
  "finished",
  "pending",
  "canceled",
];

export const appointmentReminder = [
  "none",
  "on day of event",
  "10 minutes before",
  "15 minutes before",
  "30 minutes before",
  "1 hour before",
  "2 hours before",
  "1 day before",
  "2 days before",
  "1 week before",
  "2 weeks before",
];

export const appointmentRecurrenceUnit = [
  "day",
  "week",
  "month",
  "year"
];

export type appointmentStatusEnum = typeof appointmentStatus[number]
export type appointmentReminderEnum = typeof appointmentReminder[number]
export type appointmentRecurrenceUnitEnum = typeof appointmentRecurrenceUnit[number]

export type AppointmentItem = {
  appointment_id: number
  title: string
  description?: string
  start_at: Date
  start_time?: string
  duration?: number
  status: appointmentStatusEnum
  location?: string
  reminder_preset?: appointmentReminderEnum
  reccurence_group: ReccurenceGroup
  created_at: Date
  updated_at: Date
}

export type ReccurenceGroup = {
  id?: number
  wedding_id?: number,
  anchor_date?: Date,
  reccurence_interval: number
  reccurence_unit: appointmentRecurrenceUnitEnum
  reccurence_count: number
  created_at?: Date
  updated_at?: Date
}

export type AppointmentArrayProps = {
  appointments: AppointmentItem[]
}