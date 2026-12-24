import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "py-2 hover:text-accent cursor-pointer inline-flex items-center justify-center gap-2 sm:whitespace-nowrap rounded-lg text-sm font-medium transition-[color,box-shadow] disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-secondary-foreground shadow-xs hover:text-secondary-foreground hover:bg-primary/90",
        destructive:
          "bg-destructive text-white shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40",
        secondary:
          "bg-secondary text-secondary-foreground shadow-xs hover:bg-secondary/80",
        outline:
          "border-2 border-border bg-background shadow-xs text-accent hover:bg-card-secondary",
        ghost:
          "text-foreground hover:bg-sidebar-accent",
        action:
          "px-0 py-0 bg-transparent",
        link:
          "text-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "sm:h-11 px-4 has-[>svg]:px-3",
        xs: "size-8",
        sm: "sm:h-8 rounded-md px-3 has-[>svg]:px-2.5",
        lg: "sm:h-10 rounded-md px-6 has-[>svg]:px-4",
        icon: "size-8 sm:size-10",
        noinset: "py-1"
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
