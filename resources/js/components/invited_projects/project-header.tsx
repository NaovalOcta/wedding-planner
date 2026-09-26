import { Link, usePage } from "@inertiajs/react";
import { dashboard } from "@/routes/project";
import { invited_projects as member_manage_project } from "@/routes/member";
import { dashboardNavDataDummy } from "@/dummy_data/dashboardNav";

interface ProjectHeaderProps {
  title: string,
  description: string,
  variant?: 'start' | 'center',
}

export default function ProjectHeader({ title, description, variant = "start" }: ProjectHeaderProps) {
  const { url } = usePage();
  const isAdmin = url.startsWith('/admin');

  return (
    <>
      {/* Header */}
      <div className={`w-full mb-6 flex justify-between gap-4 ${variant === 'start' ? 'items-center sm:items-start' : 'items-center'} text-center break-all sm:break-normal`}>
        <div className={`w-full gap-5 flex flex-col items-start`}>
          <Link
            href={isAdmin ? dashboard({
              id: dashboardNavDataDummy.projectData.id,
              role: dashboardNavDataDummy.role
            }) : member_manage_project()
            }
            className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
          >
            <i className="fa-solid fa-arrow-left" />
            <span>
              Manage Wedding Project
            </span>
          </Link>
          <div className={`${variant === 'start' ? 'items-start' : 'mx-auto mt-20 items-center'} flex flex-col`}>
            <h1 className="text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
              {title}
            </h1>
            <p className="mt-1 text-sm text-muted-foreground">
              {description}
            </p>
          </div>
        </div>
      </div>
    </>
  )
}