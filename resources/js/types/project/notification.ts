export const categoryStatus = [
  'rsvp',
  'task',
  'budget',
  'event'
];

export type CategoryStatusEnum = typeof categoryStatus[number]

export interface NotificationItem {
  notification_id: number;
  title: string;
  message: string;
  read_status: boolean;
  date: Date;
  source_type: CategoryStatusEnum;
  action_url?: string;
}