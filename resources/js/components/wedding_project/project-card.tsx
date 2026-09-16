import { manage_project_edit } from "@/routes";
import { Link } from '@inertiajs/react';
import { Button } from "../ui/button";

type ProjectCardProps = {
  status: 'completed' | 'in progress' | 'canceled';
  weddingName: string;
  weddingDate: string;
  weddingLocation: string;
  weddingGuests: number;
}

export default function ProjectCard({
  status,
  weddingName,
  weddingDate,
  weddingLocation,
  weddingGuests
}: ProjectCardProps) {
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

  return (
    <>
      {/* Wedding Project Card */}
      <div className="flex flex-col border-2 border-border shadow-sm bg-card dark:border-sidebar-border rounded-2xl">
        {/* Wedding Status */}
        <div className={`p-3 ${getStatusBannerColor(status)} text-white`}>
          <p className={`px-3 max-w-fit rounded-full ${getStatusTextColor(status)} text-sm capitalize font-medium truncate`}>
            {status}
          </p>
        </div>
        {/* Wedding Data */}
        <div className="h-full flex flex-col justify-between gap-4">
          {/* Main Info */}
          <div className="pt-4 px-4 sm:px-5 space-y-3">
            <h1 className="text-lg sm:text-xl text-foreground font-semibold truncate" title={weddingName}>
              {weddingName}
            </h1>
            <div className="space-y-1.5 min-w-0">
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-regular fa-calendar-days fa-fw shrink-0"></i>
                <p className="truncate">{weddingDate}</p>
              </div>
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-solid fa-location-dot fa-fw shrink-0"></i>
                <p className="truncate" title={weddingLocation}>{weddingLocation}</p>
              </div>
              <div className="flex items-center gap-2.5 text-muted-foreground text-sm min-w-0">
                <i className="fa-solid fa-users fa-fw shrink-0"></i>
                <p className="truncate">{weddingGuests} Guests</p>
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
              <Link href={manage_project_edit({ id: 1 })}>
                <i className="fa-solid fa-arrow-up-right-from-square fa-fw"></i>
                <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                  Open
                </span>
              </Link>
            </Button>
            {/* Edit Button */}
            <Button
              variant="action"
              className="group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-orange-400 transition-all duration-300 shrink-0"
              asChild
            >
              <Link href={manage_project_edit({ id: 1 })}>
                <i className="fa-solid fa-pen-clip fa-fw"></i>
                <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                  Edit
                </span>
              </Link>
            </Button>
            {/* Delete Button */}
            <Button
              variant="action"
              className="group h-8 p-1 sm:px-2 flex items-center gap-1.5 text-sm text-muted-foreground hover:text-red-400 transition-all duration-300 shrink-0"
              onClick={() => {
                const isConfirmed = window.confirm("Apakah kamu yakin ingin menghapus data ini?");
                if (isConfirmed) { }
              }}
              asChild
            >
              <div className="flex items-center gap-1.5 cursor-pointer">
                <i className="fa-solid fa-trash-can fa-fw"></i>
                <span className="max-w-0 overflow-hidden whitespace-nowrap opacity-0 transition-all duration-300 group-hover:max-w-20 group-hover:opacity-100 text-xs sm:text-sm font-medium">
                  Delete
                </span>
              </div>
            </Button>
          </div>
        </div>
      </div>
    </>
  )
}