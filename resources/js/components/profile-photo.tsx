import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';

export default function ProfilePhoto({
    photoUrl,
    name,
    size = 'sm',
}: {
    photoUrl: string | null;
    name: string;
    size?: 'sm' | 'md' | 'lg';
}) {
    const getInitials = useInitials();
    return (
        <Avatar
            className={cn(
                'border-border overflow-hidden rounded-full border shadow-sm',
                {
                    'h-8 w-8': size === 'sm',
                    'h-12 w-12': size === 'md',
                    'h-18 w-18 text-2xl': size === 'lg',
                },
            )}
        >
            <AvatarImage
                src={photoUrl ?? undefined}
                alt={name}
                className="object-cover"
            />
            <AvatarFallback className="bg-accent text-white dark:bg-neutral-700 dark:text-white">
                {getInitials(name)}
            </AvatarFallback>
        </Avatar>
    );
}
