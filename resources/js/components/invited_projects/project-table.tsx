import { edit as admin_manage_project_edit } from "@/routes/admin/manage_project";
import { Link, usePage } from '@inertiajs/react';
import { Button } from "../ui/button";
import { WeddingProjectArrayProps } from "@/types/wedding-projects";

export default function ProjectTable({ projects }: WeddingProjectArrayProps) {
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

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // Panggil fungsi delete/Inertia router di sini
    }
  };

  const handleLeave = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin keluar dari proyek ini?")) {
      // Panggil fungsi leave/Inertia router di sini
    }
  };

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
                  <td className="px-5 py-4 font-semibold text-foreground whitespace-nowrap max-w-50 truncate" title={project.wedding_name}>
                    {project.wedding_name}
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
                      <span>{project.wedding_date}</span>
                    </div>
                  </td>

                  {/* Lokasi */}
                  <td className="px-5 py-4 whitespace-nowrap text-muted-foreground max-w-45 truncate" title={project.wedding_address.venue}>
                    <div className="flex items-center gap-2">
                      <i className="fa-solid fa-location-dot fa-fw text-xs shrink-0"></i>
                      <span className="truncate">{project.wedding_address.venue}, {project.wedding_address.city}</span>
                    </div>
                  </td>

                  {/* Jumlah Tamu */}
                  <td className="px-5 py-4 whitespace-nowrap text-muted-foreground">
                    <div className="flex items-center gap-2">
                      <i className="fa-solid fa-users fa-fw text-xs shrink-0"></i>
                      <span>{project.wedding_guests} Guests</span>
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
                        <Link href={""}>
                          <i className="fa-solid fa-arrow-up-right-from-square fa-fw"></i>
                        </Link>
                      </Button>

                      {/* Edit (Admin) / Leave (Member) */}
                      {isAdmin ? (
                        <Button
                          variant="action"
                          size="sm"
                          className="h-8 px-2 text-muted-foreground hover:text-orange-400 transition-colors"
                          title="Edit Project"
                          asChild
                        >
                          <Link href={admin_manage_project_edit({ id: Number(project.id) })}>
                            <i className="fa-solid fa-pen-clip fa-fw"></i>
                          </Link>
                        </Button>
                      ) : (
                        <Button
                          variant="action"
                          size="sm"
                          className="h-8 px-2 text-muted-foreground hover:text-red-400 transition-colors"
                          title="Leave Project"
                          onClick={() => handleLeave(project.id)}
                        >
                          <i className="fa-solid fa-right-from-bracket fa-fw"></i>
                        </Button>
                      )}

                      {/* Delete Button (Admin Only) */}
                      {isAdmin && (
                        <Button
                          variant="action"
                          size="sm"
                          className="h-8 px-2 text-muted-foreground hover:text-red-400 transition-colors"
                          title="Delete Project"
                          onClick={() => handleDelete(project.id)}
                        >
                          <i className="fa-solid fa-trash-can fa-fw"></i>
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