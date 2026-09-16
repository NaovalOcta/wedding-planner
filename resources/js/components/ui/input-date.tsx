import * as React from "react"

import { cn } from "@/lib/utils"

function InputDate({ className, ...props }: React.ComponentProps<"input">) {
  return (
    <div className="relative flex items-center w-full">
      <input
        type="date"
        data-slot="input"
        className={cn(
          "hover:border-accent border-input file:text-foreground placeholder:text-muted-foreground selection:bg-secondary selection:text-primary-foreground flex h-9 w-full min-w-0 rounded-md border bg-transparent px-3 py-1 text-base shadow-xs transition-[color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm",
          "focus-visible:border-accent focus-visible:shadow-accent focus-visible:ring-ring/50 focus-visible:ring-[3px]",
          "aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
          "cursor-pointer",
          "[&::-webkit-calendar-picker-indicator]:absolute [&::-webkit-calendar-picker-indicator]:inset-0 [&::-webkit-calendar-picker-indicator]:w-full [&::-webkit-calendar-picker-indicator]:h-full [&::-webkit-calendar-picker-indicator]:opacity-0 [&::-webkit-calendar-picker-indicator]:cursor-pointer [&::-webkit-calendar-picker-indicator]:z-10",
          className
        )}
        {...props}
      />
      <i className="fa-regular fa-calendar-days pointer-events-none absolute right-3 text-muted-foreground text-sm z-0" />
    </div>
  )
}

export { InputDate }