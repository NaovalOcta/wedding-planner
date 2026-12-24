import { cva, type VariantProps } from "class-variance-authority"

import { cn } from "@/lib/utils"

const iconVariants = cva(
  "sm:fa-lg leading-none ",
  {
    variants: {
      iconVariant: {
        folder:
          "fa-solid fa-folder-open text-accent",
        "in progress":
          "fa-solid fa-file-pen text-blue-500",
        completed:
          "fa-solid fa-file-circle-check text-green-500",
        canceled:
          "fa-solid fa-file-circle-xmark text-red-500",
      },
    },
    defaultVariants: {
      iconVariant: "folder",
    },
  }
)

type ProjectDashboardCardProps = {
  title: string;
  count: number;
  iconVariant: string;
};

export default function ProjectDashboardCard({
  title,
  count,
  iconVariant,
}: ProjectDashboardCardProps & VariantProps<typeof iconVariants>) {
  const getIconContainerColor = (iconVariant: string) => {
    if (iconVariant === "in progress") {
      return "bg-blue-100";
    } else if (iconVariant === "completed") {
      return "bg-green-100";
    } else if (iconVariant === "canceled") {
      return "bg-red-100";
    } else {
      return "bg-card-secondary";
    }
  }

  return (
    <>
      {/* Dashboard Card */}
      <div className="p-4 gap-5 flex flex-col sm:flex-row items-center rounded-lg border border-border shadow-xs bg-card text-center sm:text-start">
        <div className={`w-10 h-10 sm:w-15 sm:h-15 flex items-center justify-center rounded-full ${getIconContainerColor(iconVariant)}`}>
          <i className={cn(iconVariants({ iconVariant }))}></i>
        </div>
        <div className="space-y-1">
          <h1 className="text-sm font-semibold text-muted-foreground">
            {title}
          </h1>
          <p className="text-2xl font-bold">{count}</p>
        </div>
      </div>
    </>
  );
}