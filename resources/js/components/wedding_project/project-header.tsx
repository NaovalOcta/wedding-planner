import { manage_project } from "@/routes";
import { Link } from "@inertiajs/react";

interface ProjectHeaderProps {
  title: string;
  description: string;
}

export default function ProjectHeader({ title, description }: ProjectHeaderProps) {
  return (
    <>
      {/* Header */}
      <div className="mb-6 flex items-center justify-between gap-4 text-center sm:text-start break-all sm:break-normal">
        <div className="gap-5 flex flex-col items-start">
          <Link
            href={manage_project()}
            className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
          >
            <i className="fa-solid fa-arrow-left" />
            <span>
              Manage Wedding Project
            </span>
          </Link>
          <div>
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