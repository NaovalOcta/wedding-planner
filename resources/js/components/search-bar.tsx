import * as React from "react"

import { cn } from "@/lib/utils"

function SearchBar({ className, type, ...props }: React.ComponentProps<"input">) {
  return (
    <div className="w-full md:max-w-md px-5 py-1 gap-5 group focus-within:border-accent focus-within:text-foreground focus-within:shadow-md flex items-center bg-white rounded-lg border border-input shadow-xs">
      <i className="fa-solid fa-magnifying-glass text-muted-foreground focus-within:text-foreground transition-color duration-300"></i>
      <input
        type={type}
        data-slot="input"
        className={cn(
          "w-full min-w-0 h-11",
          "flex text-base focus:outline-0",
          "",
          className
        )}
        {...props}
      />
    </div>
  )
}

export { SearchBar }
