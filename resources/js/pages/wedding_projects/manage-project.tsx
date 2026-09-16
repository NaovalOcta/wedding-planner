import { Head, Link } from '@inertiajs/react';
import { PlaceholderPattern } from '@/components/ui/placeholder-pattern';
import { manage_project, manage_project_create } from '@/routes';
import { Button } from '@/components/ui/button';
import ProjectCard from '@/components/wedding_project/project-card';
import ProjectDashboardCard from '@/components/wedding_project/project-dashboard-card';

export default function ManageProject() {
  return (
    <>
      <Head title="Manage Project" />
      <div className="m-5 sm:m-10 space-y-5">
        <div className="break-all sm:break-normal gap-5 flex flex-col sm:flex-row justify-between items-center text-center sm:text-start">
          <div>
            <h1 className="text-3xl text-foreground font-semibold">Project Management</h1>
            <p className="text-muted-foreground">Kelola projek pernikahanmu disini</p>
          </div>
          <Button className="hover:text-white">
            <Link href={manage_project_create()} className="flex flex-row items-center">
              <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
              <p>Buat Proyek Baru</p>
            </Link>
          </Button>
        </div>
        <div className="gap-7 grid grid-cols-1 sm:grid-cols-[repeat(auto-fit,minmax(250px,1fr))]">
          <ProjectDashboardCard
            title="Total Project"
            count={3}
            iconVariant="folder"
          />
          <ProjectDashboardCard
            title="In Progress"
            count={1}
            iconVariant="in progress"
          />
          <ProjectDashboardCard
            title="Completed"
            count={1}
            iconVariant="completed"
          />
          <ProjectDashboardCard
            title="Canceled"
            count={1}
            iconVariant="canceled"
          />
        </div>
        <div className="bg-card flex p-5 sm:p-10 gap-10 flex-1 flex-col overflow-x-auto rounded-xl border border-border shadow-sm">
          <div className="gap-8 grid grid-cols-1 sm:grid-cols-[repeat(auto-fill,minmax(300px,1fr))]">
            <ProjectCard
              status="in progress"
              weddingName="Dian & Bagas"
              weddingDate="20 Desember 2024"
              weddingLocation="The Allure Grand Ballroom, Jakarta"
              weddingGuests={120}
            />
            <ProjectCard
              status="completed"
              weddingName="Rudi & Sari"
              weddingDate="12 April 2024"
              weddingLocation="Hotel Indonesia, Jakarta"
              weddingGuests={60}
            />
            <ProjectCard
              status="canceled"
              weddingName="Budi & Wati"
              weddingDate="24 Januari 2025"
              weddingLocation="Hotel Sentosa, Bandung"
              weddingGuests={200}
            />
            <div className="border-border dark:border-sidebar-border relative aspect-video overflow-hidden rounded-xl border">
              <PlaceholderPattern className="absolute inset-0 size-full stroke-neutral-900/20 dark:stroke-neutral-100/20" />
            </div>
          </div>
        </div>
      </div>
    </>
  );
}

ManageProject.layout = {
  breadcrumbs: [
    {
      title: 'Manage Project',
      href: manage_project(),
    },
  ],
};

