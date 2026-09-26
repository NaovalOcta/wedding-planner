export type ProjectItem = {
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

export type ProjectArrayProps = {
  projects: ProjectItem[];
};

export type ProjectProps = {
  project: ProjectItem;
};