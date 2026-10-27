import { edit as admin_manage_project_edit } from "@/routes/admin/manage_project";
import { Link, usePage } from '@inertiajs/react';
import { Button } from "../ui/button";
import { WeddingProjectProps } from "@/types/wedding-projects";
import { dashboard as project_dashboard } from "@/routes/project";

export default function ProjectCard({ project }: WeddingProjectProps) {
  const { url } = usePage();
  const isAdmin = url.startsWith('/admin');

  const getStatusTextColor = (status: string) => {
    switch (status) {
      case 'completed':
        return 'bg-card-tag-completed';
      case 'canceled':
        return 'bg-card-tag-canceled';
      case 'in progress':
      default:
        return 'bg-card-tag-in-progress';
    }
  };

  const getStatusBannerColor = (status: string) => {
    switch (status) {
      case 'completed':
        return 'bg-card-banner-completed';
      case 'canceled':
        return 'bg-card-banner-canceled';
      case 'in progress':
      default:
        return 'bg-card-banner-in-progress';
    }
  };

  const handleAction = (id: number, action: string) => {
    if (action == 'canceled' && window.confirm("Apakah kamu yakin ingin membatalkan proyek ini?")) {
      // Panggil fungsi leave/Inertia router di sini
    }
    else if (action == 'leave' && window.confirm("Apakah kamu yakin ingin keluar dari proyek ini?")) {
      // Panggil fungsi leave/Inertia router di sini
    }
    else if (action == 'delete' && window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // Panggil fungsi delete/Inertia router di sini
    }
  }

  const handleCanceled = (id: number) => {

  };

  const handleLeave = (id: number) => {

  };

  const handleDelete = (id: number) => {

  };

  return (
    <>
      {/* Wedding Project Card */}
      <div className="flex flex-col border-2 border-border shadow-sm bg-card dark:border-sidebar-border rounded-2xl">
        {/* Wedding Status */}
        <div className={`p-3 ${getStatusBannerColor(project.status)} text-white rounded-t-lg`}>
          <p className={`px-3 max-w-fit rounded-full ${getStatusTextColor(project.status)} text-sm capitalize font-medium truncate`}>
            {project.status}
          </p>
        </div>
        {/* Wedding Data */}
        <div className="h-full flex flex-col justify-between gap-4">
          {/* Main Info */}
          <div className="pt-4 px-4 sm:px-5 space-y-3">
            <h1 className="text-lg sm:text-xl text-foreground font-semibold truncate" title={project.wedding_name}>
              {project.wedding_name}
            </h1>
            <div className="space-y-1.5 min-w-0">
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-regular fa-calendar-days fa-fw shrink-0"></i>
                <p className="truncate">{project.wedding_date}</p>
              </div>
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-solid fa-location-dot fa-fw shrink-0"></i>
                <p className="truncate">{project.wedding_address.venue}</p>
              </div>
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-solid fa-users fa-fw shrink-0"></i>
                <p className="truncate">{project.wedding_guests} Guests</p>
              </div>
            </div>
          </div>
          {/* Footer Actions / Buttons */}
          <div className="border-t border-border px-4 flex items-center justify-start gap-2 overflow-x-auto no-scrollbar">
            {/* Open Button */}
            <Button
              variant="action"
              className="group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-blue-500 transition-all duration-300 shrink-0"
              asChild
            >
              <Link href={isAdmin ? project_dashboard({ role: "admin", id: project.id })
                : project_dashboard({ role: "member", id: project.id })}
              >
                <i className="fa-solid fa-arrow-up-right-from-square fa-fw"></i>
                <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                  Open
                </span>
              </Link>
            </Button>
            {/* Edit Button */}
            <Button
              variant="action"
              className={`group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground ${project.status == 'canceled' ? 'hover:text-emerald-500' : 'hover:text-orange-400'}  transition-all duration-300 shrink-0`}
              asChild
            >
              {isAdmin ? (
                project.status == 'canceled' ? (
                  <Link href={""}>
                    <i className="fa-solid fa-rotate-left fa-fw"></i>
                    <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                      Restore
                    </span>
                  </Link>
                ) : (
                  <Link href={admin_manage_project_edit({ id: project.id })}>
                    <i className="fa-solid fa-pen-clip fa-fw"></i>
                    <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                      Edit
                    </span>
                  </Link>
                )

              ) : (
                <Button
                  variant="action"
                  className="group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-red-400 transition-all duration-300 shrink-0"
                  onClick={() => handleAction(project.id, 'leave')}
                  asChild
                >
                  <div className="flex items-center gap-1.5 cursor-pointer">
                    <i className="fa-solid fa-right-from-bracket fa-fw"></i>
                    <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                      Leave
                    </span>
                  </div>
                </Button>
              )}
            </Button>
            {/* Delete Button */}
            {isAdmin && (
              <Button
                variant="action"
                className="group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-red-400 transition-all duration-300 shrink-0"
                onClick={() => project.status == 'canceled' ? handleAction(project.id, 'delete') : handleAction(project.id, 'canceled')}
                asChild
              >
                <div className="flex items-center gap-1.5 cursor-pointer">
                  <i className="fa-solid fa-trash-can fa-fw"></i>
                  <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                    Delete
                  </span>
                </div>
              </Button>
            )}
          </div>
        </div>
      </div>
    </>
  )
}