export type EventRundownItem = {
  id: number
  event_id: number
  activity_name: string
  description?: string,
  start_at: Date
  end_at: Date
  created_at: Date
  updated_at: Date
}

export type EventRundownArrayProps = {
  eventRundowns: EventRundownItem[]
}

export type EventRundownProps = {
  eventRundown: EventRundownItem;
}



