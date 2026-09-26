import { ProjectItem } from "@/types/wedding-projects";

type DashboardNavDataProps = {
  role: 'admin' | 'member';
  projectData: ProjectItem;
}

const dummyProject: ProjectItem = {
  id: 1,
  status: 'in progress',
  weddingName: 'Wedding',
  groomName: 'Groom',
  brideName: 'Bride',
  weddingDate: '2024-01-01',
  weddingTime: '10:00',
  weddingGuests: 100,
  initialGuest: 100,
  description: 'description',
  weddingCity: 'City',
  weddingVenue: 'Venue',
  weddingAddress: 'Address',
}

export const dashboardNavDataDummy: DashboardNavDataProps = {
  role: 'admin',
  projectData: dummyProject,
}