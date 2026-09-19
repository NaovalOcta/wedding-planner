import { Link, usePage } from "@inertiajs/react";
import { manage_project as admin_manage_project } from "@/routes/admin";
import { manage_project as member_manage_project } from "@/routes/member";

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
      <div className={`w-full mb-6 flex items-center justify-between gap-4 ${variant === 'start' ? 'items-center sm:items-start' : 'items-center'} text-center break-all sm:break-normal`}>
        <div className={`w-full gap-5 flex flex-col items-start`}>
          <Link
            href={isAdmin ? admin_manage_project() : member_manage_project()}
            className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
          >
            <i className="fa-solid fa-arrow-left" />
            <span>
              Manage Wedding Project
            </span>
          </Link>
          <div className={`${variant === 'start' ? '' : 'mx-auto mt-20'} flex flex-col items-center`}>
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