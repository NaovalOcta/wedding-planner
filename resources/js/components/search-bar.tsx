import type { ComponentProps } from 'react';
import { Search } from 'lucide-react';
import { cn } from '@/lib/utils';

export function SearchBar({
    className,
    type = 'search',
    ...props
}: ComponentProps<'input'>) {
    return (
        <div className="group border-input bg-card focus-within:border-accent flex w-full items-center gap-5 rounded-lg border px-5 shadow-xs">
            <Search
                aria-hidden="true"
                className="text-muted-foreground size-4 shrink-0"
            />
            <input
                type={type}
                className={cn(
                    'flex h-11 w-full min-w-0 bg-transparent text-sm focus:outline-0',
                    className,
                )}
                {...props}
            />
        </div>
    );
}
