export type WeddingProjectItem = {
  id: number,
  status: 'completed' | 'in progress' | 'canceled',
  wedding_name: string,
  groom_name?: string,
  bride_name?: string,
  wedding_date?: string,
  wedding_time?: string,
  wedding_guests?: number,
  initial_guest_count?: number,
  rsvp_deadline_days_before?: number,
  description?: string,
  wedding_address: {
    venue?: string,
    address?: string,
    city?: string
  }
};

export type WeddingProjectArrayProps = {
  projects: WeddingProjectItem[];
};

export type WeddingProjectProps = {
  project: WeddingProjectItem;
};