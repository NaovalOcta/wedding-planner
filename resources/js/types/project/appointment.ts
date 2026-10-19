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

export type appointmentStatusEnum = typeof appointmentStatus[number]
export type appointmentReminderEnum = typeof appointmentReminder[number]

export type AppointmentItem = {
  appointment_id: number
  title: string
  description?: string
  start_at: Date
  duration?: number
  status: appointmentStatusEnum
  location?: string
  reccurence_enabled?: boolean
  reccurence_interval?: number
  reccurence_unit?: string
  reccurence_count?: number
  reminder_enabled?: boolean
  reminder_offset?: number
  reminder_unit?: appointmentReminderEnum
  created_at: Date
  updated_at: Date
}

export type AppointmentArrayProps = {
  appointments: AppointmentItem[]
}