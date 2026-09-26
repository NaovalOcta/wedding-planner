import { Link, usePage } from '@inertiajs/react';
import { Button } from "../ui/button";
import { ProjectArrayProps } from "@/types/wedding-projects";
import { dashboard as project_dashboard } from "@/routes/project";

export default function ProjectTable({ projects }: ProjectArrayProps) {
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
    else if (action == 'restore' && window.confirm("Apakah kamu yakin ingin mengembalikan proyek ini?")) {
      // Panggil fungsi restore/Inertia router di sini
    }
  }

  return (
    <div className="w-full overflow-hidden rounded-2xl border-2 border-border bg-card shadow-sm dark:border-sidebar-border">
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm text-foreground">
          {/* Header Tabel */}
          <thead className="border-b border-border bg-muted/50 text-xs uppercase text-muted-foreground">
            <tr>
              <th scope="col" className="px-5 py-3.5 font-semibold">Nama Proyek</th>
              <th scope="col" className="px-5 py-3.5 font-semibold">Status</th>
              <th scope="col" className="px-5 py-3.5 font-semibold">Tanggal</th>
              <th scope="col" className="px-5 py-3.5 font-semibold">Lokasi</th>
              <th scope="col" className="px-5 py-3.5 font-semibold">Tamu</th>
              <th scope="col" className="px-5 py-3.5 font-semibold">Aksi</th>
            </tr>
          </thead>

          {/* Body Tabel */}
          <tbody className="divide-y divide-border">
            {projects.length > 0 ? (
              projects.map((project) => (
                <tr
                  key={project.id}
                  className="transition-colors hover:bg-muted/30"
                >
                  {/* Nama Proyek */}
                  <td className="px-5 py-4 font-semibold text-foreground whitespace-nowrap max-w-50 truncate" title={project.weddingName}>
                    {project.weddingName}
                  </td>

                  {/* Status Badge */}
                  <td className="px-5 py-4 whitespace-nowrap">
                    <p className={`px-3 max-w-fit rounded-full ${getStatusTextColor(project.status)} text-sm text-white capitalize font-medium truncate`}>
                      {project.status}
                    </p>
                  </td>

                  {/* Tanggal */}
                  <td className="px-5 py-4 whitespace-nowrap text-muted-foreground">
                    <div className="flex items-center gap-2">
                      <i className="fa-regular fa-calendar-days fa-fw text-xs shrink-0"></i>
                      <span>{project.weddingDate}</span>
                    </div>
                  </td>

                  {/* Lokasi */}
                  <td className="px-5 py-4 whitespace-nowrap text-muted-foreground max-w-45 truncate" title={project.weddingVenue}>
                    <div className="flex items-center gap-2">
                      <i className="fa-solid fa-location-dot fa-fw text-xs shrink-0"></i>
                      <span className="truncate">{project.weddingVenue}, {project.weddingCity}</span>
                    </div>
                  </td>

                  {/* Jumlah Tamu */}
                  <td className="px-5 py-4 whitespace-nowrap text-muted-foreground">
                    <div className="flex items-center gap-2">
                      <i className="fa-solid fa-users fa-fw text-xs shrink-0"></i>
                      <span>{project.weddingGuests} Guests</span>
                    </div>
                  </td>

                  {/* Tombol Aksi */}
                  <td className="px-5 py-4 whitespace-nowrap">
                    <div className="flex items-center justify-start gap-1">
                      {/* Open Button */}
                      <Button
                        variant="action"
                        size="sm"
                        className="h-8 px-2 text-muted-foreground hover:text-blue-500 transition-colors"
                        title="Open Project"
                        asChild
                      >
                        <Link href={isAdmin ? project_dashboard({ role: "admin", id: project.id })
                          : project_dashboard({ role: "member", id: project.id })}
                        >
                          <i className="fa-solid fa-arrow-up-right-from-square fa-fw"></i>
                        </Link>
                      </Button>

                      {/* Restore (Cancelled) / Leave (In Progress or Completed) */}
                      {project.status == 'canceled' ? (
                        <Button
                          variant="action"
                          size="sm"
                          className="h-8 px-2 text-muted-foreground hover:text-emerald-500 transition-colors"
                          title="Restore Project"
                          onClick={() => handleAction(project.id, project.status == 'canceled' ? "restore" : "leave")}
                        >
                          <i className="fa-solid fa-rotate-left fa-fw"></i>
                        </Button>
                      ) : (
                        <Button
                          variant="action"
                          size="sm"
                          title="Leave Project"
                          className="h-8 px-2 text-muted-foreground hover:text-red-500 transition-colors"
                          onClick={() => handleAction(project.id, 'leave')}
                          asChild
                        >
                          <div className="flex items-center gap-1.5 cursor-pointer">
                            <i className="fa-solid fa-right-from-bracket fa-fw"></i>
                          </div>
                        </Button>
                      )}
                    </div>
                  </td>
                </tr>
              ))
            ) : (
              <tr>
                <td colSpan={6} className="px-5 py-8 text-center text-muted-foreground">
                  Tidak ada data proyek pernikahan.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}