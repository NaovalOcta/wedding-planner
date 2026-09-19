export type WeddingProjectItem = {
  id: number;
  status: 'completed' | 'in progress' | 'canceled';
  weddingName: string;
  groomName?: string,
  brideName?: string,
  weddingDate?: string;
  weddingTime?: string;
  weddingGuests?: number;
  initialGuest?: number,
  description?: string,
  weddingCity?: string,
  weddingVenue?: string,
  weddingAddress?: string,
};

export type WeddingProjectArrayProps = {
  projects: WeddingProjectItem[];
};

export type WeddingProjectProps = {
  project: WeddingProjectItem;
};